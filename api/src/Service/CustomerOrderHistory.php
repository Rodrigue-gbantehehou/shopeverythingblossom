<?php

namespace App\Service;

use App\Entity\CustomerOrder;
use App\Entity\Payment;
use App\Entity\User;
use App\Payment\FeexPayProviderDefinition;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

/**
 * What a signed-in customer sees of the orders that are not paid. One line per order whatever the number of attempts,
 * payable again for 24 hours, then hidden. Nothing is deleted: the admin keeps every order and attempt.
 */
final class CustomerOrderHistory
{
    public const RETRY_WINDOW = '24 hours';
    public const UNPAID = ['payment_failed', 'payment_expired'];
    /** Pending attempts brought up to date when the history is opened; the scheduled task does the others. */
    private const REFRESHED_ATTEMPTS = 2;

    public function __construct(private readonly EntityManagerInterface $entityManager, private readonly FeexPayPaymentService $feexPay)
    {
    }

    /** Reading the attempts resets the entity manager: call this before loading anything else. */
    public function refreshPending(User $user): void
    {
        $ids = $this->entityManager->getRepository(Payment::class)->createQueryBuilder('payment')->select('payment.id')->join('payment.order', 'o')
            ->andWhere('o.customer = :user')->andWhere('payment.provider = :provider')->andWhere('payment.status = :pending')
            ->andWhere('payment.providerReference IS NOT NULL OR payment.expiresAt <= :now')
            ->setParameter('user', $user->getId())->setParameter('provider', FeexPayProviderDefinition::CODE)->setParameter('pending', 'pending')->setParameter('now', new \DateTimeImmutable())
            ->orderBy('payment.createdAt', 'DESC')->setMaxResults(self::REFRESHED_ATTEMPTS)->getQuery()->getSingleColumnResult();
        foreach ($ids as $id) $this->feexPay->refresh((string) $id);
    }

    /** Orders of this customer that are shown to them. */
    public function visible(User $user): QueryBuilder
    {
        $now = new \DateTimeImmutable();
        $query = $this->entityManager->getRepository(CustomerOrder::class)->createQueryBuilder('o')
            ->andWhere('o.customer = :customer')->setParameter('customer', $user->getId())
            ->andWhere('o.createdAt > :limit OR NOT (o.status IN (:unpaid) OR (o.status = :waiting AND EXISTS (SELECT any_payment.id FROM '.Payment::class.' any_payment WHERE any_payment.order = o)'
                .' AND NOT EXISTS (SELECT live.id FROM '.Payment::class.' live WHERE live.order = o AND live.status = :waiting AND live.expiresAt > :now)))')
            ->setParameter('limit', $now->modify('-'.self::RETRY_WINDOW))->setParameter('unpaid', self::UNPAID)->setParameter('waiting', 'pending')->setParameter('now', $now);
        $replaced = $this->replacedOrders($user);
        if ($replaced !== []) $query->andWhere('o.id NOT IN (:replaced)')->setParameter('replaced', $replaced);

        return $query;
    }

    public function find(User $user, string $orderId): ?CustomerOrder
    {
        $order = $this->visible($user)->andWhere('o.id = :id')->setParameter('id', strtolower($orderId))->getQuery()->getOneOrNullResult();

        return $order instanceof CustomerOrder ? $order : null;
    }

    public static function retryUntil(CustomerOrder $order): \DateTimeImmutable
    {
        return $order->getCreatedAt()->modify('+'.self::RETRY_WINDOW);
    }

    /** @param list<Payment> $payments @return array{state: string, canRetry: bool, retryUntil: string}|null null once the order is no longer waiting for a payment */
    public static function paymentState(CustomerOrder $order, array $payments): ?array
    {
        if ($order->getStatus() !== 'pending' && !in_array($order->getStatus(), self::UNPAID, true)) return null;
        $until = self::retryUntil($order);

        return [
            'state' => $order->getStatus() === 'pending' ? 'verifying' : 'failed',
            'canRetry' => $order->getStatus() !== 'pending' && $until > new \DateTimeImmutable() && self::isFeexPayOnly($payments),
            'retryUntil' => $until->format(DATE_ATOM),
        ];
    }

    /** Older providers cannot be read again before a new attempt, so their orders cannot be paid again. @param list<Payment> $payments */
    public static function isFeexPayOnly(array $payments): bool
    {
        foreach ($payments as $payment) if ($payment->getProvider() !== FeexPayProviderDefinition::CODE) return false;

        return $payments !== [];
    }

    /**
     * Trying again from the cart creates another order for the same articles. Only the last one is shown and can be paid.
     *
     * @return list<string>
     */
    private function replacedOrders(User $user): array
    {
        $rows = $this->entityManager->getConnection()->fetchAllAssociative(
            'SELECT o.id, o.status, o.created_at, (SELECT MAX(p.checkout_cart_id) FROM payment p WHERE p.order_id = o.id) cart,'
            .' (SELECT GROUP_CONCAT(i.product_id, \':\', i.quantity ORDER BY i.product_id) FROM order_item i WHERE i.order_id = o.id) articles'
            .' FROM customer_order o WHERE o.customer_id = ? AND o.created_at > ? ORDER BY o.created_at DESC, o.id',
            [$user->getId(), (new \DateTimeImmutable('-'.self::RETRY_WINDOW))->format('Y-m-d H:i:s')],
        );
        $latest = $replaced = [];
        foreach ($rows as $row) {
            if ($row['cart'] === null || $row['articles'] === null) continue;
            $key = $row['cart'].'|'.$row['articles'];
            if (in_array($row['status'], self::UNPAID, true) && isset($latest[$key]) && $latest[$key] > $row['created_at']) $replaced[] = (string) $row['id'];
            $latest[$key] ??= $row['created_at'];
        }

        return $replaced;
    }
}
