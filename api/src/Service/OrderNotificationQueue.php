<?php

namespace App\Service;

use App\Entity\CustomerOrder;
use App\Entity\OrderNotification;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Service\ResetInterface;

/** Records the e-mails of a paid order in the same transaction as the payment, so none is lost or doubled. */
final class OrderNotificationQueue implements ResetInterface
{
    private bool $hasNew = false;

    public function __construct(private readonly EntityManagerInterface $entityManager, private readonly OrderAlertSettingsService $alerts)
    {
    }

    /** The caller holds the lock on the order row and flushes. */
    public function add(CustomerOrder $order): void
    {
        $repository = $this->entityManager->getRepository(OrderNotification::class);
        $kinds = $this->alerts->activeRecipients() === [] ? [OrderNotification::CUSTOMER] : [OrderNotification::CUSTOMER, OrderNotification::STORE];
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
