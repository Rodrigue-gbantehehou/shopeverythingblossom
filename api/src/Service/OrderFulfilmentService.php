<?php

namespace App\Service;

use App\Entity\CustomerOrder;
use App\Entity\OrderStatusHistory;
use App\Entity\Shipment;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/** Moves a paid order to "shipped" then "delivered" once all its shipments have reached that step. Never moves it back. */
final readonly class OrderFulfilmentService
{
    /** Orders that are paid and still have goods to send. A double payment to refund is excluded on purpose. */
    public const SHIPPABLE = ['processing', 'paid_stock_review', 'shipped', 'delivered'];

    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function canShip(CustomerOrder $order): bool
    {
        return in_array($order->getStatus(), self::SHIPPABLE, true);
    }

    /** Call first in a transaction: a cancellation at the same moment then waits, or is seen. */
    public function lockForShipping(CustomerOrder $order): bool
    {
        $this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);

        return $this->canShip($order);
    }

    /** Call inside a transaction, after the shipment changes are flushed. */
    public function syncStatus(CustomerOrder $order): void
    {
        $this->entityManager->lock($order, LockMode::PESSIMISTIC_WRITE);
        $this->entityManager->refresh($order);
        $statuses = array_map(static fn (Shipment $shipment): string => $shipment->getStatus(), $this->entityManager->getRepository(Shipment::class)->findBy(['order' => $order]));
        if ($statuses === [] || in_array('pending', $statuses, true)) return;

        $target = in_array('shipped', $statuses, true) ? 'shipped' : 'delivered';
        $from = $target === 'shipped' ? ['processing', 'paid_stock_review'] : ['processing', 'paid_stock_review', 'shipped'];
        if (!in_array($order->getStatus(), $from, true)) return;

        $order->setStatus($target)->addStatusHistory(new OrderStatusHistory($target, 'Shipment status updated by the store.'));
        $this->entityManager->flush();
    }
}
