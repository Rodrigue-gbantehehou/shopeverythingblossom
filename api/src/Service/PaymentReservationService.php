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
    public const ABANDONED = 'abandoned';

    public function __construct(private readonly EntityManagerInterface $entityManager, private readonly CouponUsageService $couponUses) {}

    /** Restores the quantities and the coupon use held by an unpaid attempt exactly once. */
    public function release(CustomerOrder $order): void
    {
        $this->returnReserved($order);
        $this->couponUses->giveBack($order);
        $this->closeCart($order, false);
    }

    private function returnReserved(CustomerOrder $order): void
    {
        foreach ($order->getItems() as $item) {
            $quantity = $item->getReservedQuantity();
            if ($quantity === 0 || $item->getProductId() === null) continue;
            $product = $this->entityManager->find(Product::class, $item->getProductId(), LockMode::PESSIMISTIC_WRITE);
            if (!$product instanceof Product) throw new \RuntimeException('A reserved product no longer exists.');
            $product->setStockQuantity($product->getStockQuantity() + $quantity);
            $item->setReservedQuantity(0);
        }
    }

    /** Gives back all the articles that this order holds or has taken; a paid order keeps its coupon use. The caller holds the lock on the order. @return int number of articles returned */
    public function cancel(CustomerOrder $order, bool $isPaid): int
    {
        $returned = 0;
        $quantities = [];
        foreach ($order->getItems() as $item) {
            $this->entityManager->refresh($item);
            $returned += $item->getReservedQuantity();
            if ($item->getStockTaken() > 0 && $item->getProductId() !== null) $quantities[$item->getProductId()] = ($quantities[$item->getProductId()] ?? 0) + $item->getStockTaken();
            $item->setStockTaken(0);
        }
        $this->returnReserved($order);
        ksort($quantities);
        foreach ($quantities as $productId => $quantity) {
            $product = $this->entityManager->find(Product::class, $productId, LockMode::PESSIMISTIC_WRITE);
            // Deleted since the sale: there is no stock to correct.
            if (!$product instanceof Product) continue;
            $product->setStockQuantity($product->getStockQuantity() + $quantity);
            $returned += $quantity;
        }
        if (!$isPaid) $this->couponUses->giveBack($order);
        $this->closeCart($order, false);

        return $returned;
    }

    /**
     * The stock was already taken when the attempt was created. After a late success it was given back: it is not taken again,
     * and the order is marked for a stock check.
     */
    public function settle(CustomerOrder $order, ?string $cartId = null): void
    {
        foreach ($order->getItems() as $item) $item->setStockTaken($item->getStockTaken() + $item->getReservedQuantity())->setReservedQuantity(0);
        $this->couponUses->keep($order);
        $this->closeCart($order, true);

        // The cart was reopened after a failure. If it still holds what was just paid, empty it so it is not paid again.
        $cart = $cartId === null ? null : $this->entityManager->find(ShoppingCart::class, $cartId);
        if (!$cart instanceof ShoppingCart || $cart->getActiveCheckoutOrderId() !== null) return;
        if (self::holdsSameItems($cart, $order)) $cart->clearItems();
    }

    public static function holdsSameItems(ShoppingCart $cart, CustomerOrder $order): bool
    {
        $ordered = $current = [];
        foreach ($order->getItems() as $item) $ordered[(string) $item->getProductId()] = $item->getQuantity();
        foreach ($cart->getItems() as $item) $current[$item->getProduct()->getId()] = $item->getQuantity();
        ksort($ordered);
        ksort($current);

        return $ordered !== [] && $ordered === $current;
    }

    /** An order can have several attempts: once another one is paid, the end of this one changes neither the order nor its stock. */
    private function closeOrder(CustomerOrder $order, string $status, string $note): void
    {
        // The store may be cancelling this order at the same moment.
        $this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);
        if ($order->getStatus() !== 'pending') return;
        foreach ($order->getItems() as $item) $this->entityManager->refresh($item);
        $order->setStatus($status)->addStatusHistory(new \App\Entity\OrderStatusHistory($status, $note));
        $this->release($order);
    }

    /** This cart was already paid through another attempt: give the stock back and leave nothing to pay. */
    public function settleDuplicate(CustomerOrder $order): void
    {
        $cart = $this->entityManager->getRepository(ShoppingCart::class)->findOneBy(['activeCheckoutOrderId' => $order->getId()]);
        $this->release($order);
        if ($cart instanceof ShoppingCart) $cart->clearItems();
    }

    /**
     * The customer says that the request was cancelled. This is only a declaration: the order stays pending and keeps
     * its stock until the provider answers, the attempt expires, or a new attempt takes its place.
     */
    public function markAbandoned(Payment $payment): bool
    {
        return $this->entityManager->wrapInTransaction(function (EntityManagerInterface $em) use ($payment): bool {
            $locked = $em->find(Payment::class, $payment->getId(), LockMode::PESSIMISTIC_WRITE);
            if (!$locked instanceof Payment || $locked->getStatus() !== 'pending') return false;
            if ($locked->getFailureCode() === self::ABANDONED) return true;
            $locked->setFailureCode(self::ABANDONED);
            if ($locked->getOrder()->getStatus() === 'pending') $locked->getOrder()->addStatusHistory(new \App\Entity\OrderStatusHistory('pending', 'The customer reported a cancelled request. Waiting for the provider.'));
            $em->flush();
            return true;
        });
    }

    /** Hands the stock of an abandoned attempt over to a new one. Must run in the transaction that creates the new attempt. */
    public function replaceAbandoned(string $orderId): bool
    {
        $em = $this->entityManager;
        $em->getConnection()->executeQuery('SELECT id FROM customer_order WHERE id = ? FOR UPDATE', [$orderId]);
        $payment = $this->abandonedPayment($orderId);
        if ($payment === null) return false;
        $em->refresh($payment, LockMode::PESSIMISTIC_WRITE);
        if ($payment->getStatus() !== 'pending' || $payment->getFailureCode() !== self::ABANDONED) return false;
        $payment->setStatus('expired');
        $payment->getOrder()->setStatus('payment_expired')->addStatusHistory(new \App\Entity\OrderStatusHistory('payment_expired', 'Replaced by a new attempt after the customer reported a cancelled request.'));
        $this->release($payment->getOrder());
        $em->flush();
        return true;
    }

    /** @return array<string, int> quantities by product that an abandoned attempt still holds for this cart */
    public function heldByAbandonedAttempt(ShoppingCart $cart): array
    {
        $payment = $cart->getActiveCheckoutOrderId() === null ? null : $this->abandonedPayment($cart->getActiveCheckoutOrderId());
        $held = [];
        foreach ($payment?->getOrder()->getItems() ?? [] as $item) $held[(string) $item->getProductId()] = $item->getReservedQuantity();
        return $held;
    }

    private function abandonedPayment(string $orderId): ?Payment
    {
        return $this->entityManager->getRepository(Payment::class)->findOneBy(['order' => $orderId, 'status' => 'pending', 'failureCode' => self::ABANDONED]);
    }

    public function expire(Payment $payment): bool
    {
        return $this->entityManager->wrapInTransaction(function (EntityManagerInterface $em) use ($payment): bool {
            $locked = $em->find(Payment::class, $payment->getId(), LockMode::PESSIMISTIC_WRITE);
            if (!$locked instanceof Payment || $locked->getStatus() !== 'pending' || $locked->getExpiresAt() === null || $locked->getExpiresAt() > new \DateTimeImmutable()) return false;
            $locked->setStatus('expired');
            $this->closeOrder($locked->getOrder(), 'payment_expired', 'Payment attempt expired.');
            $em->flush();
            return true;
        });
    }

    /** Closes an attempt that the provider never accepted, so the customer can retry at once. */
    public function failUnsent(Payment $payment, string $failureCode, ?string $detail = null): bool
    {
        return $this->entityManager->wrapInTransaction(function (EntityManagerInterface $em) use ($payment, $failureCode, $detail): bool {
            $locked = $em->find(Payment::class, $payment->getId(), LockMode::PESSIMISTIC_WRITE);
            if (!$locked instanceof Payment || $locked->getStatus() !== 'pending' || $locked->getProviderReference() !== null) return false;
            $locked->setStatus('failed')->setFailureCode($failureCode);
            $this->closeOrder($locked->getOrder(), 'payment_failed', mb_substr(($failureCode === \App\Payment\FeexPayProviderDefinition::NETWORK_CLOSED ? 'FeexPay answered that this network is not available for the shop.' : 'Payment request was not accepted by the provider.').($detail === null ? '' : ' '.$detail), 0, 255));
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
