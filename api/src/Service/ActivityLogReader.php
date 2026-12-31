<?php

namespace App\Service;

use App\Activity\ActivityContext;
use App\Activity\ActivityRecorder;
use App\Entity\User;
use App\Exception\AccessManagementException;
use App\Repository\RefreshTokenRepository;
use App\Security\AccessAreas;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

/** Reads the activity log and the open sessions of the team. Nothing here changes a line of the log. */
final readonly class ActivityLogReader
{
    public const EXPORT_LIMIT = 5000;
    public const CATEGORIES = ['signin', 'orders', 'catalog', 'content', 'customers', 'team', 'settings'];

    public function __construct(private Connection $connection, private EntityManagerInterface $entityManager, private RefreshTokenRepository $refreshTokens, private ActivityContext $context, private ActivityRecorder $activity)
    {
    }

    /** @param array<string, mixed> $filters @return array{items: list<array<string, mixed>>, total: int} */
    public function page(array $filters, int $page, int $size): array
    {
        [$where, $values] = $this->conditions($filters);

        return [
            'items' => $this->rows($where, $values, $size, ($page - 1) * $size),
            'total' => (int) $this->connection->fetchOne("SELECT COUNT(*) FROM activity_log WHERE $where", $values),
        ];
    }

    /** @param array<string, mixed> $filters @return array{items: list<array<string, mixed>>, total: int} The newest lines, up to the limit. */
    public function export(array $filters): array
    {
        $result = $this->page($filters, 1, self::EXPORT_LIMIT);
        $this->activity->record('settings', 'log_exported', 'activity_log');

        return $result;
    }

    /** @return list<string> E-mail addresses of the team members found in the log. */
    public function people(): array
    {
        return $this->connection->fetchFirstColumn("SELECT DISTINCT actor_email FROM activity_log WHERE actor_type = 'team' AND actor_email IS NOT NULL ORDER BY actor_email LIMIT 200");
    }

    /** @return list<array<string, mixed>> */
    public function sessions(User $actor): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT t.family_id, t.started_at, t.created_at, t.expires_at, t.ip, t.device, u.id AS user_id, u.email FROM refresh_token t'
            .' INNER JOIN user_account u ON u.id = t.user_id'
            .' WHERE t.revoked_at IS NULL AND t.expires_at > ? AND EXISTS (SELECT 1 FROM user_role_assignment a WHERE a.user_id = u.id)'
            .' ORDER BY t.created_at DESC LIMIT 200',
            [(new \DateTimeImmutable())->format('Y-m-d H:i:s')],
        );
        $current = $this->context->sessionId();

        return array_map(static fn (array $row): array => [
            'id' => $row['family_id'],
            'email' => $row['email'],
            'own' => $row['user_id'] === $actor->getId(),
            'current' => $row['family_id'] === $current,
            'startedAt' => self::date($row['started_at']),
            'lastSeenAt' => self::date($row['created_at']),
            'ip' => $row['ip'],
            'device' => $row['device'],
        ], $rows);
    }

    /** Closes one session of the team. Its access already given stays valid for the rest of its 15 minutes. */
    public function disconnect(User $actor, string $sessionId): bool
    {
        return $this->entityManager->wrapInTransaction(function () use ($actor, $sessionId): bool {
            $userId = $this->connection->fetchOne('SELECT user_id FROM refresh_token WHERE family_id = ? AND revoked_at IS NULL LIMIT 1', [$sessionId]);
            $user = is_string($userId) ? $this->entityManager->find(User::class, $userId) : null;
            if (!$user instanceof User || $user->getAssignedRoles()->isEmpty()) return false;
            if (array_diff(AccessAreas::known($user->getActivePermissionCodes()), $actor->getActivePermissionCodes()) !== []) {
                throw new AccessManagementException('account_stronger', 'This account has rights that you do not have. You cannot disconnect it.', 403);
            }
            $this->refreshTokens->revokeFamily($sessionId, new \DateTimeImmutable());
            $this->activity->record('signin', 'disconnected', 'user', $user->getId(), $user->getEmail());

            return true;
        });
    }

    /** @param array<string, mixed> $filters @return array{string, list<string>} */
    private function conditions(array $filters): array
    {
        [$where, $values] = [['1 = 1'], []];
        $person = is_string($filters['person'] ?? null) ? $filters['person'] : '';
        if (in_array($person, ['team', 'customer', 'system', 'visitor'], true)) [$where[], $values[]] = ['actor_type = ?', $person];
        elseif ($person !== '') [$where[], $values[]] = ['actor_email = ?', mb_strtolower($person)];
        if (in_array($filters['type'] ?? null, self::CATEGORIES, true)) [$where[], $values[]] = ['category = ?', $filters['type']];
        foreach (['from' => 'occurred_at >= ?', 'to' => 'occurred_at < ?'] as $name => $condition) {
            $date = self::moment($filters[$name] ?? null);
            if ($date !== null) [$where[], $values[]] = [$condition, $date];
        }
        $search = is_string($filters['q'] ?? null) ? mb_substr(trim($filters['q']), 0, 100) : '';
        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $where[] = '(object_label LIKE ? OR actor_email LIKE ? OR object_id = ?)';
            array_push($values, $like, $like, $search);
        }

        return [implode(' AND ', $where), $values];
    }

    private static function moment(mixed $text): ?string
    {
        if (!is_string($text) || preg_match('/^\d{4}-\d{2}-\d{2}T[\d:.]+(?:Z|[+-]\d{2}:\d{2})$/', $text) !== 1) return null;
        try {
            return (new \DateTimeImmutable($text))->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
        } catch (\Exception) {
            return null;
        }
    }

    /** @param list<string> $values @return list<array<string, mixed>> */
    private function rows(string $where, array $values, int $limit, int $offset): array
    {
        $rows = $this->connection->fetchAllAssociative("SELECT * FROM activity_log WHERE $where ORDER BY id DESC LIMIT $limit OFFSET $offset", $values);

        return array_map(static fn (array $row): array => [
            'id' => (string) $row['id'],
            'at' => self::date($row['occurred_at']),
            'category' => $row['category'],
            'action' => $row['action'],
            'source' => $row['source'],
            'actorType' => $row['actor_type'],
            'actorEmail' => $row['actor_email'],
            'actorRoles' => $row['actor_roles'],
            'objectType' => $row['object_type'],
            'objectId' => $row['object_id'],
            'objectLabel' => $row['object_label'],
            'changes' => json_decode((string) $row['changes'], true) ?? [],
            'ip' => $row['ip'],
            'device' => $row['device'],
            'country' => $row['country'],
        ], $rows);
    }

    private static function date(?string $date): ?string
    {
        return $date === null ? null : (new \DateTimeImmutable($date))->format(DATE_ATOM);
    }
}
