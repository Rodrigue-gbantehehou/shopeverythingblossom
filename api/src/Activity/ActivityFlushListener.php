<?php

namespace App\Activity;

use App\Entity as E;
use App\Security\AccessAreas;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\PersistentCollection;
use Doctrine\ORM\UnitOfWork;
use Psr\Log\LoggerInterface;

/**
 * Sees every change that Doctrine is about to save and adds the matching lines to the same transaction, so a new action
 * of the administration is logged without having to think about it. Direct SQL and bulk DQL updates are not seen here.
 */
#[AsDoctrineListener(event: Events::onFlush)]
final readonly class ActivityFlushListener
{
    /** An order or a payment reaches these because of what the provider or the time limit says, not because of the visitor. */
    private const DECIDED_BY_SYSTEM = ['paid', 'failed', 'expired', 'processing', 'payment_failed', 'payment_expired', 'paid_stock_review', 'paid_refund_due', 'cancelled_refund_due'];

    public function __construct(private ActivityContext $context, private ActivityRecorder $recorder, private LoggerInterface $logger)
    {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $unit = $em->getUnitOfWork();
        $lines = [];
        foreach ([UnitOfWork::STATE_NEW => $unit->getScheduledEntityInsertions(), UnitOfWork::STATE_MANAGED => $unit->getScheduledEntityUpdates(), UnitOfWork::STATE_REMOVED => $unit->getScheduledEntityDeletions()] as $state => $entities) {
            foreach ($entities as $entity) $this->collect($lines, $em, $entity, $state);
        }
        foreach ($unit->getScheduledCollectionUpdates() as $collection) $this->collectLinks($lines, $collection);

        foreach ($lines as $line) {
            foreach ($this->describe($line) as $row) {
                $log = $this->recorder->entity(...$row);
                $em->persist($log);
                $unit->computeChangeSet($em->getClassMetadata(E\ActivityLog::class), $log);
            }
        }
    }

    /** @param array<int, array<string, mixed>> $lines */
    private function collect(array &$lines, EntityManagerInterface $em, object $entity, int $state): void
    {
        $class = $em->getClassMetadata($entity::class)->getName();
        $rule = ActivityFields::ENTITIES[$class] ?? null;
        if ($rule === null || !$this->isInScope($rule[0])) return;
        $root = self::root($entity);
        $isRoot = $root === $entity;
        $line = &$lines[spl_object_id($root)];
        $line ??= ['root' => $root, 'category' => $rule[1], 'state' => UnitOfWork::STATE_MANAGED, 'changes' => []];
        if ($isRoot) $line['state'] = $state;

        $unit = $em->getUnitOfWork();
        $changeSet = $state === UnitOfWork::STATE_REMOVED ? array_map(static fn (mixed $value): array => [$value, null], $unit->getOriginalEntityData($entity)) : $unit->getEntityChangeSet($entity);
        $suffix = !$isRoot && method_exists($entity, 'getLocale') ? '.'.$entity->getLocale() : '';
        foreach ($rule[2] as $field => $kind) {
            if (!isset($changeSet[$field]) || $changeSet[$field] instanceof PersistentCollection) continue;
            [$before, $after] = $changeSet[$field];
            if ($before instanceof PersistentCollection || $after instanceof PersistentCollection || $before instanceof \Doctrine\Common\Collections\Collection || $after instanceof \Doctrine\Common\Collections\Collection) continue;
            if ($kind === 'setting') {
                if ($entity instanceof E\SiteSetting) foreach (ActivityFields::setting($entity->getKey(), $before, $after) as $change) $line['raw'][] = $change;
                continue;
            }
            if (is_object($before) && !$before instanceof \DateTimeInterface) $before = self::label($before);
            if (is_object($after) && !$after instanceof \DateTimeInterface) $after = self::label($after);
            // A translation can be removed and added again in one save: that is one change.
            [$kind, $ownCurrency] = [...explode(':', $kind), null];
            $known = $line['changes'][$field.$suffix] ?? [null, null, null];
            $line['changes'][$field.$suffix] = [$kind, $known[1] ?? $before, $known[2] ?? $after, $kind !== 'money' ? null : $ownCurrency ?? (method_exists($entity, 'getCurrency') ? $entity->getCurrency() : 'XOF')];
        }
    }

    /** @param array<int, array<string, mixed>> $lines */
    private function collectLinks(array &$lines, PersistentCollection $collection): void
    {
        $owner = $collection->getOwner();
        $field = $collection->getMapping()->fieldName;
        $kind = $owner === null ? null : ActivityFields::ENTITIES[$collection->getMapping()->sourceEntity][2][$field] ?? null;
        if ($kind === null || !$this->isInScope(ActivityFields::ENTITIES[$collection->getMapping()->sourceEntity][0])) return;
        $lines[spl_object_id($owner)] ??= ['root' => $owner, 'category' => ActivityFields::ENTITIES[$collection->getMapping()->sourceEntity][1], 'state' => UnitOfWork::STATE_MANAGED, 'changes' => []];
        $before = $collection->getSnapshot();
        $after = $collection->toArray();
        if ($kind === 'access') {
            $codes = static fn (array $permissions): array => array_values(array_map(static fn (E\Permission $permission): string => $permission->getCode(), $permissions));
            [$old, $new] = [$codes($before), $codes($after)];
            $levels = AccessAreas::levels($new);
            foreach (AccessAreas::levels($old) as $area => $level) $lines[spl_object_id($owner)]['changes']["access.$area"] = ['code', $level, $levels[$area], null];
            // Rights that the sections do not show as a level.
            [$added, $removed] = [array_values(array_diff($new, $old)), array_values(array_diff($old, $new))];
            if (AccessAreas::levels($old) === $levels && ($added !== [] || $removed !== [])) $lines[spl_object_id($owner)]['changes']['otherRights'] = ['list', $removed, $added, null];

            return;
        }
        $names = static function (array $items): array {
            $names = array_map(self::label(...), array_values($items));
            sort($names);

            return $names;
        };
        $lines[spl_object_id($owner)]['changes'][$field] = ['list', $names($before), $names($after), null];
    }

    /** @param array<string, mixed> $line @return list<array{0: string, 1: string, 2: string, 3: ?string, 4: ?string, 5: list<array<string, mixed>>, 6: ?array<string, ?string>, 7?: string}> */
    private function describe(array $line): array
    {
        $root = $line['root'];
        $class = (new \ReflectionClass($root))->isAnonymous() ? 'object' : (new \ReflectionClass($root))->getShortName();
        $type = strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $class));
        $action = [UnitOfWork::STATE_NEW => 'created', UnitOfWork::STATE_MANAGED => 'updated', UnitOfWork::STATE_REMOVED => 'deleted'][$line['state']];
        try {
            $changes = $line['raw'] ?? [];
            foreach ($line['changes'] as $field => [$kind, $before, $after, $currency]) {
                if ($before === $after || ($before instanceof \DateTimeInterface && $after instanceof \DateTimeInterface && $before == $after)) continue;
                // Nothing to say about a field left empty, or false or "none", on something new.
                if ($action === 'created' && in_array($after, [null, '', [], AccessAreas::NONE], true)) continue;
                $changes[] = ActivityFields::change($field, $kind, $action === 'created' ? null : $before, $after, $currency);
            }
            $rows = match (true) {
                $root instanceof E\User => $this->account($root, $action, $changes),
                $root instanceof E\CustomerOrder, $root instanceof E\Payment, $root instanceof E\Shipment, $root instanceof E\OrderRefund => $this->order($root, $type, $action, $changes),
                $root instanceof E\SiteSetting => $changes === [] ? [] : [['settings', 'updated', 'setting', null, $root->getKey(), $changes, $root->getKey() === 'payment.naira_rate' ? ActivityContext::system() : null]],
                default => $changes === [] && $action === 'updated' ? [] : [[$line['category'], $action, $type, $root->getId(), self::label($root), $changes, null]],
            };

            return $rows;
        } catch (\Throwable $exception) {
            // A mistake in the wording must not stop a payment: a short line is kept, and the reason goes to the error log.
            $this->logger->error('The activity log could not describe a change on {type}: {reason}.', ['type' => $type, 'reason' => $exception->getMessage()]);

            return [[$line['category'], $action, $type, method_exists($root, 'getId') ? $root->getId() : null, null, [], null]];
        }
    }

    /** @param list<array<string, mixed>> $changes */
    private function account(E\User $user, string $action, array $changes): array
    {
        $anonymous = $this->context->user() === null && $this->context->source() === 'shop';
        $actor = $anonymous ? $this->context->person($user) : null;
        $fields = array_column($changes, null, 'field');
        $rows = [];
        if ($action === 'updated' && isset($fields['password'])) $rows[] = ['signin', 'password_changed', 'user', $user->getId(), $user->getEmail(), [], $actor];
        // Set when a link is sent, emptied when it is used.
        elseif ($action === 'updated' && isset($fields['passwordResetTokenHash']) && $user->getPasswordResetTokenHash() !== null) $rows[] = ['signin', 'password_requested', 'user', $user->getId(), $user->getEmail(), [], $this->context->person($user)];
        unset($fields['password'], $fields['passwordResetTokenHash']);
        $isTeam = !$user->getAssignedRoles()->isEmpty() || isset($fields['assignedRoles']);
        // A buyer who opens or edits an account is not followed.
        if ($fields !== [] && ($isTeam || $this->context->source() !== 'shop')) $rows[] = [$isTeam ? 'team' : 'customers', $action, 'user', $user->getId(), $user->getEmail(), array_values($fields), $actor];

        return $rows;
    }

    /** @param list<array<string, mixed>> $changes */
    private function order(E\CustomerOrder|E\Payment|E\Shipment|E\OrderRefund $root, string $type, string $action, array $changes): array
    {
        if ($changes === [] && $action === 'updated') return [];
        $order = $root instanceof E\CustomerOrder ? $root : $root->getOrder();
        if ($action === 'created') $changes = array_values(array_filter($changes, static fn (array $change): bool => $change['field'] !== 'note'));
        if ($action === 'created' && $root instanceof E\CustomerOrder) {
            $changes[] = ActivityFields::change('items', 'list', null, array_map(static fn (E\OrderItem $item): string => $item->getQuantity().' × '.$item->getProductName(), $root->getItems()->toArray()));
        }
        $source = $this->context->source();
        $actor = null;
        if ($source === 'shop') {
            $decided = $action === 'updated' && ($root instanceof E\CustomerOrder || $root instanceof E\Payment) && in_array($root->getStatus(), self::DECIDED_BY_SYSTEM, true);
            $actor = $decided ? ActivityContext::system() : $this->context->person($this->context->user(), $order->getEmail());
            if ($decided) $source = 'payment_check';
        }

        // FeexPay is read again before a cancellation: what it answers is not a decision of the administrator.
        if ($source === 'admin' && $action === 'updated' && ($root instanceof E\Payment || ($root instanceof E\CustomerOrder && in_array($root->getStatus(), ['processing', 'payment_failed', 'payment_expired', 'paid_stock_review', 'paid_refund_due'], true)))) [$actor, $source] = [ActivityContext::system(), 'payment_check'];

        return [['orders', $action, $type === 'customer_order' ? 'order' : $type, $root->getId(), $order->getOrderNumber(), $changes, $actor, $source]];
    }

    private function isInScope(string $scope): bool
    {
        // The scheduled task and the shop change the stock because of an order, which has its own line.
        return $scope === ActivityFields::ALL || !in_array($this->context->source(), ['shop', 'webhook', 'schedule'], true);
    }

    private static function root(object $entity): object
    {
        return match (true) {
            $entity instanceof E\ProductTranslation => $entity->getProduct(),
            $entity instanceof E\ProductImageTranslation => $entity->getImage(),
            $entity instanceof E\CategoryTranslation => $entity->getCategory(),
            $entity instanceof E\CampaignBannerTranslation => $entity->getBanner(),
            $entity instanceof E\CmsPageTranslation => $entity->getPage(),
            $entity instanceof E\FaqTranslation => $entity->getFaqItem(),
            $entity instanceof E\CouponTranslation => $entity->getCoupon(),
            $entity instanceof E\NewsletterCampaignTranslation => $entity->getCampaign(),
            $entity instanceof E\OrderStatusHistory => $entity->getOrder(),
            default => $entity,
        };
    }

    private static function label(object $object): string
    {
        $translated = static function (iterable $translations, string $getter): ?string {
            $names = [];
            foreach ($translations as $translation) $names[$translation->getLocale()] = $translation->$getter();

            return $names['en'] ?? (array_values($names)[0] ?? null);
        };

        return (string) match (true) {
            $object instanceof E\Product => $translated($object->getTranslations(), 'getName') ?? $object->getSlug(),
            $object instanceof E\ProductImage => self::label($object->getProduct()),
            $object instanceof E\Category => $translated($object->getTranslations(), 'getName') ?? $object->getSlug(),
            $object instanceof E\CampaignBanner => $translated($object->getTranslations(), 'getHeading') ?? '',
            $object instanceof E\CmsPage => $translated($object->getTranslations(), 'getTitle') ?? $object->getKey(),
            $object instanceof E\FaqItem => $translated($object->getTranslations(), 'getQuestion') ?? '',
            $object instanceof E\Coupon => $object->getCode(),
            $object instanceof E\NewsletterCampaign, $object instanceof E\Role => $object->getName(),
            $object instanceof E\ContactMessage => $object->getSubject(),
            $object instanceof E\ProductReview => self::label($object->getProduct()),
            $object instanceof E\Permission => $object->getCode(),
            $object instanceof E\User => $object->getEmail(),
            default => '',
        };
    }
}
