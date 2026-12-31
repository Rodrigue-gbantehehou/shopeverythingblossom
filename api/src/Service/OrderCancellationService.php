<?php

namespace App\Service;

use App\Dto\RecordRefundInput;
use App\Entity\CustomerOrder;
use App\Entity\OrderNotification;
use App\Entity\OrderRefund;
use App\Entity\OrderStatusHistory;
use App\Entity\Payment;
use App\Entity\Shipment;
use App\Exception\OrderActionException;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Cancels an order, then records the refund that the store made itself. The site never sends money back.
 * Both lock the order first: two clicks or two administrators have a single effect.
 */
final readonly class OrderCancellationService
{
    public const CANCELLED = 'cancelled';
    public const REFUND_DUE = 'cancelled_refund_due';
    public const REFUNDED = 'refunded';
    /** Cancelled orders: a payment that still arrives has to be given back. */
    public const CLOSED = [self::CANCELLED, self::REFUND_DUE, self::REFUNDED];
    private const UNPAID = ['pending'];
    private const PAID = ['processing', 'paid_stock_review'];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private FeexPayPaymentService $feexPay,
        private PaymentReservationService $reservations,
        private OrderNotificationQueue $notifications,
    ) {
    }

    public static function canCancel(CustomerOrder $order): bool
    {
        return in_array($order->getStatus(), [...self::UNPAID, ...self::PAID], true);
    }

    public function cancel(string $orderId, string $reason, string $expectedStatus): void
    {
        $order = $this->entityManager->find(CustomerOrder::class, $orderId) ?? throw $this->notFound();
        // The customer may have just paid: FeexPay is asked before anything is closed.
        if (in_array($order->getStatus(), self::UNPAID, true) && !$this->feexPay->recheckOrder($orderId)) {
            throw new OrderActionException('payment_unreadable', 'The payment could not be checked with FeexPay. Try again in a moment.');
        }

        $this->locked($orderId, function (CustomerOrder $order) use ($reason, $expectedStatus): void {
            $status = $order->getStatus();
            if ($status !== $expectedStatus) {
                throw in_array($status, self::PAID, true) && in_array($expectedStatus, self::UNPAID, true)
                    ? new OrderActionException('order_now_paid', 'The customer has just paid this order.')
                    : new OrderActionException('order_changed', 'This order has changed meanwhile.');
            }
            if (!self::canCancel($order)) throw new OrderActionException('order_not_cancellable', 'This order can no longer be cancelled.');
            foreach ($this->entityManager->getRepository(Shipment::class)->findBy(['order' => $order]) as $shipment) {
                if ($shipment->getStatus() !== 'pending') throw new OrderActionException('order_shipped', 'This order has already been shipped.');
            }

            $returned = $this->reservations->cancel($order, in_array($status, self::PAID, true));
            $received = false;
            foreach ($this->entityManager->getRepository(Payment::class)->findBy(['order' => $order]) as $payment) {
                $this->entityManager->refresh($payment);
                $received = $received || self::isReceived($payment);
                // Never sent to FeexPay: it must not be sent now.
                if ($payment->getStatus() === 'pending' && $payment->getProviderReference() === null) $payment->setStatus('expired');
            }
            $target = $received ? self::REFUND_DUE : self::CANCELLED;
            $order->setStatus($target)->addStatusHistory(new OrderStatusHistory($target, sprintf('Order cancelled by the store. Articles returned to stock: %d. Reason: %s', $returned, trim($reason))));
            $this->notifications->add($order, [OrderNotification::CANCELLED]);
        });
    }

    public function recordRefund(string $orderId, RecordRefundInput $input): void
    {
        $this->entityManager->find(CustomerOrder::class, $orderId) ?? throw $this->notFound();
        $this->locked($orderId, function (CustomerOrder $order) use ($input): void {
            $payments = $this->entityManager->getRepository(Payment::class)->findBy(['order' => $order]);
            foreach ($payments as $payment) $this->entityManager->refresh($payment);
            $refunds = $this->refunds($payments);
            $payment = array_column(array_map(static fn (Payment $payment): array => ['id' => $payment->getId(), 'payment' => $payment], $payments), 'payment', 'id')[strtolower($input->paymentId)] ?? throw $this->notFound();
            if (isset($refunds[$payment->getId()])) throw new OrderActionException('already_refunded', 'This payment is already marked as refunded.');
            if (!self::isRefundDue($order, $payment, null)) throw new OrderActionException('refund_not_due', 'This payment is not to be refunded.');
            // The amount received is not kept when it differs from the expected one.
            if ($payment->getStatus() === 'paid' && $input->amountMinor > $payment->getChargedMinor()) throw new OrderActionException('refund_amount_invalid', 'The refund is higher than the payment.', 422);
            $date = new \DateTimeImmutable($input->refundedOn);
            if ($date->format('Y-m-d') > (new \DateTimeImmutable('now', new \DateTimeZone('Africa/Porto-Novo')))->format('Y-m-d') || $date->format('Y-m-d') < $payment->getCreatedAt()->format('Y-m-d')) {
                throw new OrderActionException('refund_date_invalid', 'The refund date must be between the payment and today.', 422);
            }

            $reference = trim((string) $input->reference);
            $refund = new OrderRefund($payment, $input->amountMinor, $date, $input->method, $reference === '' ? null : $reference);
            $this->entityManager->persist($refund);
            $refunds[$payment->getId()] = $refund;
            $isLast = array_filter($payments, static fn (Payment $payment): bool => self::isRefundDue($order, $payment, $refunds[$payment->getId()] ?? null)) === [];
            if ($isLast && in_array($order->getStatus(), [self::REFUND_DUE, 'paid_refund_due'], true)) $order->setStatus(self::REFUNDED);
            $order->addStatusHistory(new OrderStatusHistory($order->getStatus(), 'Refund recorded by the store.'));
            if ($isLast) $this->notifications->add($order, [OrderNotification::REFUNDED]);
        });
    }

    /** @param list<Payment> $payments @return array<string, OrderRefund> by payment */
    public function refunds(array $payments): array
    {
        $refunds = [];
        if ($payments !== []) foreach ($this->entityManager->getRepository(OrderRefund::class)->findBy(['payment' => $payments]) as $refund) $refunds[$refund->getPayment()->getId()] = $refund;

        return $refunds;
    }

    public static function isRefundDue(CustomerOrder $order, Payment $payment, ?OrderRefund $refund): bool
    {
        return $refund === null && self::isReceived($payment)
            && ($payment->getFailureCode() === PaymentWebhookProcessor::REFUND_DUE || in_array($order->getStatus(), [self::REFUND_DUE, 'paid_refund_due'], true));
    }

    /** Money arrived, even when its amount was not the expected one. */
    private static function isReceived(Payment $payment): bool
    {
        return $payment->getStatus() === 'paid' || $payment->getFailureCode() === PaymentWebhookProcessor::MISMATCH;
    }

    /** @param \Closure(CustomerOrder): void $change */
    private function locked(string $orderId, \Closure $change): void
    {
        try {
            $this->entityManager->wrapInTransaction(function (EntityManagerInterface $em) use ($orderId, $change): void {
                $order = $em->find(CustomerOrder::class, $orderId, LockMode::PESSIMISTIC_WRITE) ?? throw $this->notFound();
                $em->refresh($order);
                $change($order);
            });
        } catch (RetryableException) {
            throw new OrderActionException('order_busy', 'This order is being updated. Try again in a moment.');
        }
    }

    private function notFound(): OrderActionException
    {
        return new OrderActionException('not_found', 'Order or payment not found.', 404);
    }
}
