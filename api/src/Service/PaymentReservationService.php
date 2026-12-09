<?php

namespace App\Service;

use App\Entity\CustomerOrder;
use App\Entity\InventoryMovement;
use App\Entity\Payment;
use App\Entity\ProductVariant;
use App\Entity\ShoppingCart;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class PaymentReservationService
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function release(CustomerOrder $order): void
    {
        foreach ($order->getItems() as $item) {
            $quantity = $item->getReservedQuantity();
            if ($quantity === 0 || $item->getVariantId() === null) continue;
            $variant = $this->entityManager->find(ProductVariant::class, $item->getVariantId(), LockMode::PESSIMISTIC_WRITE);
            $stock = $variant?->getInventory();
            if ($stock !== null) $this->entityManager->lock($stock, LockMode::PESSIMISTIC_WRITE);
            if ($stock === null || $stock->getReserved() < $quantity) {
                throw new \RuntimeException('The reserved inventory no longer matches the pending order.');
            }
            $stock->setReserved($stock->getReserved() - $quantity);
            $item->setReservedQuantity(0);
        }
        $this->closeCart($order, false);
    }

    public function settle(CustomerOrder $order): void
    {
        foreach ($order->getItems() as $item) {
            $quantity = $item->getReservedQuantity();
            if ($quantity === 0 || $item->getVariantId() === null) continue;
            $variant = $this->entityManager->find(ProductVariant::class, $item->getVariantId(), LockMode::PESSIMISTIC_WRITE);
            $stock = $variant?->getInventory();
            if ($stock === null) throw new \RuntimeException('The inventory item for a paid order no longer exists.');
            $this->entityManager->lock($stock, LockMode::PESSIMISTIC_WRITE);
            if ($stock->getReserved() < $quantity || $stock->getOnHand() < $quantity) {
                throw new \RuntimeException('The reserved inventory no longer matches the paid order.');
            }
            $stock->setReserved($stock->getReserved() - $quantity);
            $stock->setOnHand($stock->getOnHand() - $quantity);
            $movement = new InventoryMovement($variant, -$quantity, 'sale');
            $movement->setReference($order->getOrderNumber());
            $this->entityManager->persist($movement);
            $item->setReservedQuantity(0);
        }
        $this->closeCart($order, true);
    }

    /** A late provider success must be recorded even after its inventory hold was released. */
    public function settleAfterExpiry(CustomerOrder $order): void
    {
        $this->closeCart($order, true);
    }

    public function expire(Payment $payment): bool
    {
        return $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($payment): bool {
            $locked = $entityManager->find(Payment::class, $payment->getId(), LockMode::PESSIMISTIC_WRITE);
            if (!$locked instanceof Payment || $locked->getStatus() !== 'pending' || $locked->getExpiresAt() === null || $locked->getExpiresAt() > new \DateTimeImmutable()) return false;
            $locked->setStatus('expired');
            $locked->getOrder()->setStatus('payment_expired')->addStatusHistory(new \App\Entity\OrderStatusHistory('payment_expired', 'Payment attempt expired.'));
            $this->release($locked->getOrder());
            $entityManager->flush();
            return true;
        });
    }

    public function expireDue(): int
    {
        $ids = $this->entityManager->getRepository(Payment::class)->createQueryBuilder('payment')
            ->select('payment.id')
            ->andWhere('payment.status = :pending')->andWhere('payment.expiresAt <= :now')
            ->setParameter('pending', 'pending')->setParameter('now', new \DateTimeImmutable())
            ->getQuery()->getSingleColumnResult();
        $expired = 0;
        foreach ($ids as $id) {
            $payment = $this->entityManager->find(Payment::class, $id);
            if ($payment instanceof Payment && $this->expire($payment)) $expired++;
        }
        return $expired;
    }

    private function closeCart(CustomerOrder $order, bool $clearItems): void
    {
        $cart = $this->entityManager->getRepository(ShoppingCart::class)->findOneBy(['activeCheckoutOrderId' => $order->getId()]);
        if (!$cart instanceof ShoppingCart) return;
        $cart->setActiveCheckoutOrderId(null);
        if ($clearItems) $cart->clearItems();
    }
}
