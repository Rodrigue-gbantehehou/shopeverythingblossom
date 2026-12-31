<?php

namespace App\Activity;

use App\Entity\ActivityLog;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** The only place that writes the activity log. */
final class ActivityRecorder
{
    /** Signed columns, in this order. */
    public const COLUMNS = ['occurred_at', 'category', 'action', 'source', 'actor_type', 'actor_id', 'actor_email', 'actor_roles', 'object_type', 'object_id', 'object_label', 'changes', 'ip', 'device', 'country'];

    private readonly string $key;
    private bool $pending = false;

    public function __construct(
        private readonly Connection $connection,
        private readonly ActivityContext $context,
        private readonly LoggerInterface $logger,
        #[Autowire('%kernel.secret%')] #[\SensitiveParameter] string $secret,
    ) {
        $this->key = hash_hmac('sha256', 'activity-log', $secret);
    }

    /**
     * Writes one line now, inside the current transaction when there is one.
     *
     * @param list<array<string, mixed>> $changes @param array<string, ?string>|null $actor
     */
    public function record(string $category, string $action, string $objectType, ?string $objectId = null, ?string $label = null, array $changes = [], ?array $actor = null): void
    {
        $this->connection->insert('activity_log', $this->row($category, $action, $objectType, $objectId, $label, $changes, $actor));
        $this->pending = true;
    }

    /** Same, for what must go on even if the log is unavailable, such as a sign-in. */
    public function tryRecord(string $category, string $action, string $objectType, ?string $objectId = null, ?string $label = null, array $changes = [], ?array $actor = null): void
    {
        try {
            $this->record($category, $action, $objectType, $objectId, $label, $changes, $actor);
        } catch (\Throwable $exception) {
            $this->logger->error('The activity log could not record "{action}": {reason}.', ['action' => $action, 'reason' => get_debug_type($exception)]);
        }
    }

    /** Line saved together with the entities of the current flush. */
    public function entity(string $category, string $action, string $objectType, ?string $objectId, ?string $label, array $changes, ?array $actor, ?string $source = null): ActivityLog
    {
        $this->pending = true;

        return new ActivityLog($this->row($category, $action, $objectType, $objectId, $label, $changes, $actor, $source));
    }

    public function takePending(): bool
    {
        [$pending, $this->pending] = [$this->pending, false];

        return $pending;
    }

    /** @param array<string, mixed> $row */
    public function sign(array $row): string
    {
        return $this->hash(json_encode(array_map(static fn (string $column): ?string => isset($row[$column]) ? (string) $row[$column] : null, self::COLUMNS), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    public function hash(string $text): string
    {
        return hash_hmac('sha256', $text, $this->key);
    }

    /** @return array<string, ?string> */
    private function row(string $category, string $action, string $objectType, ?string $objectId, ?string $label, array $changes, ?array $actor, ?string $source = null): array
    {
        $row = [
            'occurred_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
            'category' => $category,
            'action' => $action,
            'source' => $source ?? $this->context->source(),
            'object_type' => $objectType,
            'object_id' => $objectId,
            'object_label' => $label === null ? null : mb_substr(mb_scrub($label), 0, 190),
            'changes' => json_encode($changes, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
        ] + ($actor ?? ($this->context->source() === 'schedule' || str_starts_with($this->context->source(), 'console') || $this->context->source() === 'webhook' ? ActivityContext::system() : $this->context->person($this->context->user())));
        $row['signature'] = $this->sign($row);

        return $row;
    }

    /** For an address that has no account: enough to recognise one's own mistake, not enough to keep somebody's address. */
    public static function maskEmail(string $email): string
    {
        $email = mb_substr((string) preg_replace('/[^\p{L}\p{N}@._+-]/u', '', mb_scrub($email)), 0, 120);
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, null);

        return mb_substr($name, 0, 2).'…'.($domain === null ? '' : '@'.$domain);
    }
}
