<?php

namespace App\Service;

use App\Entity\CustomerOrder;
use App\Entity\Payment;
use App\Entity\Product;
use App\Entity\ShoppingCart;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class PaymentReservationService
{
    public function __construct(private readonly EntityManagerInterface $entityManager) {}

    /** Restores quantities held by an unpaid attempt exactly once. */
    public function release(CustomerOrder $order): void
    {
        foreach ($order->getItems() as $item) {
            $quantity = $item->getReservedQuantity();
            if ($quantity === 0 || $item->getProductId() === null) continue;
            $product = $this->entityManager->find(Product::class, $item->getProductId(), LockMode::PESSIMISTIC_WRITE);
            if (!$product instanceof Product) throw new \RuntimeException('A reserved product no longer exists.');
            $product->setStockQuantity($product->getStockQuantity() + $quantity);
            $item->setReservedQuantity(0);
        }
        $this->closeCart($order, false);
    }

    /** Stock was decremented atomically when the payment attempt was created. */
    public function settle(CustomerOrder $order): void
    {
        foreach ($order->getItems() as $item) $item->setReservedQuantity(0);
        $this->closeCart($order, true);
    }

    /** A late success is recorded after expiry; released stock is not deducted again. */
    public function settleAfterExpiry(CustomerOrder $order): void
    {
        foreach ($order->getItems() as $item) $item->setReservedQuantity(0);
        $this->closeCart($order, true);
    }

    public function expire(Payment $payment): bool
    {
        return $this->entityManager->wrapInTransaction(function (EntityManagerInterface $em) use ($payment): bool {
            $locked = $em->find(Payment::class, $payment->getId(), LockMode::PESSIMISTIC_WRITE);
            if (!$locked instanceof Payment || $locked->getStatus() !== 'pending' || $locked->getExpiresAt() === null || $locked->getExpiresAt() > new \DateTimeImmutable()) return false;
            $locked->setStatus('expired');
            $locked->getOrder()->setStatus('payment_expired')->addStatusHistory(new \App\Entity\OrderStatusHistory('payment_expired', 'Payment attempt expired.'));
            $this->release($locked->getOrder());
            $em->flush();
            return true;
        });
    }

    public function expireDue(): int
    {
        $ids = $this->entityManager->getRepository(Payment::class)->createQueryBuilder('payment')->select('payment.id')
            ->andWhere('payment.status = :pending')->andWhere('payment.expiresAt <= :now')->setParameter('pending', 'pending')->setParameter('now', new \DateTimeImmutable())->getQuery()->getSingleColumnResult();
        $count = 0;
        foreach ($ids as $id) { $payment = $this->entityManager->find(Payment::class, $id); if ($payment instanceof Payment && $this->expire($payment)) $count++; }
        return $count;
    }

    private function closeCart(CustomerOrder $order, bool $clearItems): void
    {
        $cart = $this->entityManager->getRepository(ShoppingCart::class)->findOneBy(['activeCheckoutOrderId' => $order->getId()]);
        if (!$cart instanceof ShoppingCart) return;
        $cart->setActiveCheckoutOrderId(null);
        if ($clearItems) $cart->clearItems();
    }
}
