<?php

namespace App\Activity;

use Doctrine\DBAL\Connection;

/**
 * Links each line to the previous one, so that a line changed, removed or added directly in the database is found.
 * Lines are linked just after their transaction: linking them inside it would make every payment wait for the others.
 */
final readonly class ActivityChainKeeper
{
    public const RETENTION = '-12 months';
    private const BATCH = 500;

    public function __construct(private Connection $connection, private ActivityRecorder $recorder)
    {
    }

    public function seal(): int
    {
        $count = 0;
        do {
            $sealed = $this->connection->transactional(function (): int {
                $chain = $this->lock();
                $rows = $this->connection->fetchAllAssociative('SELECT id, signature FROM activity_log WHERE seq IS NULL ORDER BY id LIMIT '.self::BATCH);
                foreach ($rows as $row) {
                    $chain['head_hash'] = $this->link($chain['head_hash'], ++$chain['head_seq'], $row);
                    $this->connection->executeStatement('UPDATE activity_log SET seq = ?, chain_hash = ? WHERE id = ?', [$chain['head_seq'], $chain['head_hash'], $row['id']]);
                }
                if ($rows !== []) $this->save($chain);

                return count($rows);
            });
            $count += $sealed;
        } while ($sealed === self::BATCH);

        return $count;
    }

    /** Removes the oldest lines only, never one in the middle. The chain then starts after the last line removed. */
    public function purge(?\DateTimeImmutable $before = null): int
    {
        $limit = ($before ?? new \DateTimeImmutable(self::RETENTION))->format('Y-m-d H:i:s');
        if ($this->connection->fetchOne('SELECT 1 FROM activity_log WHERE occurred_at < ? LIMIT 1', [$limit]) === false) return 0;
        $this->seal();

        return $this->connection->transactional(function () use ($limit): int {
            $chain = $this->lock();
            $kept = $this->connection->fetchOne('SELECT MIN(seq) FROM activity_log WHERE occurred_at >= ?', [$limit]);
            $last = is_numeric($kept) ? (int) $kept - 1 : (int) $chain['head_seq'];
            $hash = $this->connection->fetchOne('SELECT chain_hash FROM activity_log WHERE seq = ?', [$last]);
            if (!is_string($hash)) return 0;
            $removed = (int) $this->connection->executeStatement('DELETE FROM activity_log WHERE seq <= ?', [$last]);
            $this->save(['anchor_seq' => $last, 'anchor_hash' => $hash] + $chain);
            $this->recorder->record('settings', 'log_purged', 'activity_log', null, null, [ActivityFields::change('lines', 'number', null, $removed)], ActivityContext::system());

            return $removed;
        });
    }

    /** @return array{lines: int, waiting: int, first: ?string, last: ?string, problems: list<string>} */
    public function verify(): array
    {
        $this->seal();
        // One transaction: lines written meanwhile are not seen half-way.
        return $this->connection->transactional(function (): array {
            $chain = $this->connection->fetchAssociative('SELECT * FROM activity_chain WHERE id = 1');
            if ($chain === false) return ['lines' => 0, 'waiting' => 0, 'first' => null, 'last' => null, 'problems' => ['The chain record is missing.']];
            $problems = [];
            if (!hash_equals($this->chainSignature($chain), (string) $chain['signature']) && ((int) $chain['head_seq'] !== 0 || $chain['signature'] !== '')) $problems[] = 'The chain record was changed.';
            [$seq, $hash, $lines, $first, $last] = [(int) $chain['anchor_seq'], (string) $chain['anchor_hash'], 0, null, null];
            do {
                $rows = $this->connection->fetchAllAssociative('SELECT * FROM activity_log WHERE seq > ? ORDER BY seq LIMIT '.self::BATCH, [$seq]);
                foreach ($rows as $row) {
                    $lines++;
                    $first ??= $row['occurred_at'];
                    $last = $row['occurred_at'];
                    $current = (int) $row['seq'];
                    if ($current !== $seq + 1) $problems[] = sprintf('%d line(s) missing between number %d and number %d.', $current - $seq - 1, $seq, $current);
                    if (!hash_equals($this->recorder->sign($row), (string) $row['signature'])) $problems[] = sprintf('Line number %d (%s) was changed.', $current, $row['occurred_at']);
                    elseif ($current === $seq + 1 && !hash_equals($this->link($hash, $current, $row), (string) $row['chain_hash'])) $problems[] = sprintf('Line number %d (%s) does not follow the previous one.', $current, $row['occurred_at']);
                    [$seq, $hash] = [$current, (string) $row['chain_hash']];
                }
            } while (count($rows) === self::BATCH);
            if ($seq !== (int) $chain['head_seq']) $problems[] = sprintf('The last lines are missing: %d instead of %d.', $seq, $chain['head_seq']);
            elseif (!hash_equals((string) $chain['head_hash'], $hash)) $problems[] = 'The last line is not the expected one.';

            return ['lines' => $lines, 'waiting' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM activity_log WHERE seq IS NULL'), 'first' => $first, 'last' => $last, 'problems' => $problems];
        });
    }

    /** @return array<string, mixed> */
    private function lock(): array
    {
        return $this->connection->fetchAssociative('SELECT * FROM activity_chain WHERE id = 1 FOR UPDATE') ?: throw new \RuntimeException('The activity chain record is missing.');
    }

    /** @param array<string, mixed> $chain */
    private function save(array $chain): void
    {
        $this->connection->executeStatement(
            'UPDATE activity_chain SET head_seq = ?, head_hash = ?, anchor_seq = ?, anchor_hash = ?, signature = ? WHERE id = 1',
            [$chain['head_seq'], $chain['head_hash'], $chain['anchor_seq'], $chain['anchor_hash'], $this->chainSignature($chain)],
        );
    }

    /** @param array<string, mixed> $chain */
    private function chainSignature(array $chain): string
    {
        return $this->recorder->hash(implode('|', ['chain', $chain['head_seq'], $chain['head_hash'], $chain['anchor_seq'], $chain['anchor_hash']]));
    }

    /** @param array<string, mixed> $row */
    private function link(string $previous, int $seq, array $row): string
    {
        return $this->recorder->hash(implode('|', ['line', $previous, $seq, $row['id'], $row['signature']]));
    }
}
