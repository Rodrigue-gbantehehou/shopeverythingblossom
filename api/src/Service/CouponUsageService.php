<?php

namespace App\Service;

use App\Entity\Coupon;
use App\Entity\CustomerOrder;
use App\Entity\ShoppingCart;
use App\Util\UuidGenerator;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * One use of a coupon per order: held when the order is created, kept once it is paid, given back when it closes unpaid.
 *
 * Each order has at most one line in coupon_redemption, and only its change of state moves the counter: a second call has no
 * effect. Every method that writes runs in the transaction of the caller, which holds the lock on the order.
 */
final class CouponUsageService
{
    public function __construct(private readonly EntityManagerInterface $entityManager) {}

    /** Two orders cannot read the same last use: the second one waits here, then sees the counter of the first. */
    public function lock(?ShoppingCart $cart): void
    {
        if ($cart?->getCoupon() !== null) $this->entityManager->refresh($cart->getCoupon(), LockMode::PESSIMISTIC_WRITE);
    }

    /** An order that already holds a use still has its discount, even when it took the last one. */
    public function isHeldBy(?string $orderId, Coupon $coupon): bool
    {
        return $orderId !== null && $this->entityManager->getConnection()->fetchOne('SELECT 1 FROM coupon_redemption WHERE order_id = ? AND coupon_id = ? AND released_at IS NULL', [$orderId, $coupon->getId()]) !== false;
    }

    /** The order is saved, holds no use, and the coupon is locked. A null coupon means that this order has no discount to count. */
    public function take(CustomerOrder $order, ?Coupon $coupon, int $discountMinor): void
    {
        $connection = $this->entityManager->getConnection();
        $id = $this->lineOf($order);
        if ($coupon === null) {
            if ($id !== null) $connection->delete('coupon_redemption', ['id' => $id]);
            return;
        }
        $line = ['coupon_id' => $coupon->getId(), 'user_id' => $order->getCustomer()?->getId(), 'discount_minor' => $discountMinor, 'currency' => $order->getCurrency(), 'redeemed_at' => date('Y-m-d H:i:s'), 'released_at' => null];
        if ($id === null) $connection->insert('coupon_redemption', $line + ['id' => UuidGenerator::generate(), 'order_id' => $order->getId()]);
        else $connection->update('coupon_redemption', $line, ['id' => $id]);
        $this->count($coupon->getId(), 1);
    }

    public function giveBack(CustomerOrder $order): void
    {
        $id = $this->lineOf($order);
        if ($id !== null && $this->entityManager->getConnection()->executeStatement('UPDATE coupon_redemption SET released_at = ? WHERE id = ? AND released_at IS NULL', [date('Y-m-d H:i:s'), $id]) === 1) $this->countLine($id, -1);
    }

    /** Paid after its use was given back: the customer had the discount, so it counts again, even above the limit. */
    public function keep(CustomerOrder $order): void
    {
        $id = $this->lineOf($order);
        if ($id !== null && $this->entityManager->getConnection()->executeStatement('UPDATE coupon_redemption SET released_at = NULL WHERE id = ? AND released_at IS NOT NULL', [$id]) === 1) $this->countLine($id, 1);
    }

    /** Found without a lock, then changed by its id: a locking search on an order without a line would block the other orders. */
    private function lineOf(CustomerOrder $order): ?string
    {
        $id = $this->entityManager->getConnection()->fetchOne('SELECT id FROM coupon_redemption WHERE order_id = ?', [$order->getId()]);

        return $id === false ? null : (string) $id;
    }

    private function countLine(string $id, int $change): void
    {
        $this->count((string) $this->entityManager->getConnection()->fetchOne('SELECT coupon_id FROM coupon_redemption WHERE id = ? FOR UPDATE', [$id]), $change);
    }

    private function count(string $couponId, int $change): void
    {
        $this->entityManager->getConnection()->executeStatement('UPDATE coupon SET usage_count = GREATEST(usage_count + ?, 0) WHERE id = ?', [$change, $couponId]);
    }
}
