<?php

namespace App\Service;

use App\Entity\CustomerOrder;
use App\Entity\OrderNotification;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Service\ResetInterface;

/** Records the e-mails of an order in the same transaction as what they announce, so none is lost or doubled. */
final class OrderNotificationQueue implements ResetInterface
{
    private bool $hasNew = false;

    public function __construct(private readonly EntityManagerInterface $entityManager, private readonly OrderAlertSettingsService $alerts, private readonly TransactionalEmailSender $emails)
    {
    }

    /** The caller holds the lock on the order row and flushes. @param list<string>|null $kinds null for those of a payment */
    public function add(CustomerOrder $order, ?array $kinds = null): void
    {
        $repository = $this->entityManager->getRepository(OrderNotification::class);
        // Written by an administrator: nothing to keep for later while no e-mail can leave.
        if ($kinds !== null && !$this->emails->isReady()) return;
        $kinds ??= $this->alerts->activeRecipients() === [] ? [OrderNotification::CUSTOMER] : [OrderNotification::CUSTOMER, OrderNotification::STORE];
        foreach ($kinds as $kind) {
            if ($repository->findOneBy(['order' => $order, 'kind' => $kind]) !== null) continue;
            $this->entityManager->persist(new OrderNotification($order, $kind));
            $this->hasNew = true;
        }
    }

    /** True once after new e-mails were recorded during this request. */
    public function takeNew(): bool
    {
        $hasNew = $this->hasNew;
        $this->hasNew = false;

        return $hasNew;
    }

    public function reset(): void
    {
        $this->hasNew = false;
    }
}
