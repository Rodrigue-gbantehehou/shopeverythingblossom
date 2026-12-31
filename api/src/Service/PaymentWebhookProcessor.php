<?php

namespace App\Service;

use App\Entity\CustomerOrder;
use App\Entity\Payment;
use App\Entity\PaymentWebhookReceipt;
use App\Entity\OrderStatusHistory;
use App\Exception\PaymentWebhookException;
use App\Payment\Dto\VerifiedPaymentNotification;
use App\Payment\FeexPayCatalog;
use App\Payment\FeexPayProviderDefinition;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

/** Applies only provider-verified webhook notifications and makes event replay idempotent. */
final class PaymentWebhookProcessor
{
    private const MISMATCH = 'amount_mismatch';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PaymentReservationService $reservations,
        private readonly OrderNotificationQueue $notifications,
    )
    {
    }

    /** @return array{duplicate: bool, paymentStatus: string} */
    public function apply(string $provider, VerifiedPaymentNotification $notification): array
    {
        if (!preg_match('/^[a-z][a-z0-9_-]{1,79}$/', $provider)
            || $notification->eventId === '' || mb_strlen($notification->eventId) > 190
            || $notification->transactionReference === '' || mb_strlen($notification->transactionReference) > 190
            || !preg_match('/^[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}$/', $notification->orderId)
            || $notification->amountMinor < 0
            || ($notification->currency === null ? $notification->status === 'succeeded' : !preg_match('/^[A-Z]{3}$/', strtoupper($notification->currency)))) {
            throw new PaymentWebhookException('The verified payment notification is invalid.');
        }

        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        try {
            $receiptRepository = $this->entityManager->getRepository(PaymentWebhookReceipt::class);
            if ($receiptRepository->findOneBy(['provider' => $provider, 'eventId' => $notification->eventId]) instanceof PaymentWebhookReceipt) {
                $connection->commit();
                return ['duplicate' => true, 'paymentStatus' => 'unchanged'];
            }

            $connection->executeQuery('SELECT id FROM customer_order WHERE id = ? FOR UPDATE', [strtolower($notification->orderId)]);
            $order = $this->entityManager->find(CustomerOrder::class, strtolower($notification->orderId));
            if (!$order instanceof CustomerOrder) {
                throw new PaymentWebhookException('The verified payment references an unknown order.');
            }

            $payments = $this->entityManager->getRepository(Payment::class)->findBy([
                'order' => $order,
                'provider' => $provider,
                'providerReference' => $notification->transactionReference,
            ]);
            if ($payments === []) {
                $unreferenced = array_values(array_filter(
                    $this->entityManager->getRepository(Payment::class)->findBy(['order' => $order, 'provider' => $provider, 'providerReference' => null]),
                    static fn (Payment $candidate): bool => in_array($candidate->getStatus(), ['pending', 'expired', 'failed'], true),
                ));
                if (count($unreferenced) === 1) {
                    $payments = $unreferenced;
                }
            }

            if (count($payments) !== 1 || !$payments[0] instanceof Payment) {
                throw new PaymentWebhookException('The verified payment does not match one pending payment.');
            }
            $payment = $payments[0];
            if (!$this->isPriceOfOrder($payment, $order)) {
                throw new PaymentWebhookException('The stored payment does not match the order total.');
            }
            if (!$this->isExpectedAmount($payment, $notification)) {
                if ($notification->status === 'succeeded') {
                    $this->recordMismatch($payment, $notification);
                    $connection->commit();
                }
                throw new PaymentWebhookException('The verified payment amount or currency does not match the order.');
            }
            if ($notification->status === 'pending') {
                // Not final yet: record nothing so the provider's retry of this same event is processed later.
                $connection->rollBack();
                $this->entityManager->clear();
                return ['duplicate' => false, 'paymentStatus' => 'not_final'];
            }

            $previousStatus = $payment->getStatus();
            if ($payment->getProviderReference() === null) {
                $payment->setProviderReference($notification->transactionReference);
            }

            if ($notification->status === 'succeeded') {
                if ($notification->amountMinor !== $payment->getChargedMinor() && $payment->getCurrency() === NairaRateService::CURRENCY && $notification->amountMinor > $payment->getAmountMinor()) {
                    $payment->setBankDetails(['chargedMinor' => $notification->amountMinor] + $payment->getBankDetails());
                }
                $payment->setStatus('paid')->setFailureCode(null);
                $late = in_array($previousStatus, ['expired', 'failed'], true);
                $otherOrder = $this->orderAlreadyPaidForTheSameCart($payment, $late);
                if ($otherOrder !== null) {
                    $orderStatus = 'paid_refund_due';
                    $note = sprintf('Second payment received for the same cart, already paid with order %s. Refund this one, do not ship it.', $otherOrder);
                    $this->reservations->settleDuplicate($order);
                } else {
                    $orderStatus = $late ? 'paid_stock_review' : 'processing';
                    $note = 'Payment verified by provider webhook.';
                    if ($late) $this->reservations->settleAfterExpiry($order, $payment->getCheckoutCartId());
                    else $this->reservations->settle($order);
                }
                $order->setStatus($orderStatus)->addStatusHistory(new OrderStatusHistory($orderStatus, $note));
                $this->notifications->add($order);
            } elseif ($notification->status === 'failed' && $previousStatus === 'pending') {
                $payment->setStatus('failed')->setFailureCode($notification->failureCode);
                $order->setStatus('payment_failed')->addStatusHistory(new OrderStatusHistory('payment_failed', 'Payment attempt failed.'));
                $this->reservations->release($order);
            }

            $this->entityManager->persist(new PaymentWebhookReceipt($provider, $notification->eventId));
            $this->entityManager->flush();
            $connection->commit();

            return ['duplicate' => false, 'paymentStatus' => $payment->getStatus()];
        } catch (UniqueConstraintViolationException) {
            if ($connection->isTransactionActive()) $connection->rollBack();
            $this->entityManager->clear();
            return ['duplicate' => true, 'paymentStatus' => 'unchanged'];
        } catch (\Throwable $exception) {
            if ($connection->isTransactionActive()) $connection->rollBack();
            throw $exception;
        }
    }

    /** The amount must come from the total of this order: unchanged in both CFA francs, or at the rate frozen on the attempt in naira. */
    private function isPriceOfOrder(Payment $payment, CustomerOrder $order): bool
    {
        if (strtoupper($payment->getCurrency()) === strtoupper($order->getCurrency()) || ($payment->getCurrency() === 'XAF' && $order->getCurrency() === 'XOF')) return $payment->getAmountMinor() === $order->getTotalMinor();

        return $payment->getCurrency() === NairaRateService::CURRENCY && $order->getCurrency() === 'XOF' && $payment->getExchangeRate() !== null
            && $payment->getAmountMinor() === NairaRateService::convert($order->getTotalMinor(), $payment->getExchangeRate());
    }

    private function isExpectedAmount(Payment $payment, VerifiedPaymentNotification $notification): bool
    {
        // Only a payment that is not successful may come without a currency.
        if ($notification->currency !== null && strtoupper($notification->currency) !== strtoupper($payment->getCurrency())) return false;
        // Without a currency the amount is still in whole units, so naira are brought to kobo here.
        $amount = $notification->amountMinor * ($notification->currency === null ? FeexPayCatalog::minorUnits($payment->getCurrency()) : 1);
        if (in_array($amount, [$payment->getAmountMinor(), $payment->getChargedMinor()], true)) return true;

        // The bank page adds the fees itself, and FeexPay does not announce them beforehand.
        return $payment->getChannel() === FeexPayProviderDefinition::PAY_WITH_BANK && FeexPayProviderDefinition::isAmountWithFees($payment->getAmountMinor(), $notification->amountMinor);
    }

    /** Money was received but not the expected amount: the order is not validated, and the store can see why. */
    private function recordMismatch(Payment $payment, VerifiedPaymentNotification $notification): void
    {
        if ($payment->getFailureCode() === self::MISMATCH) return;
        $payment->setFailureCode(self::MISMATCH);
        $amount = static fn (int $minor, ?string $currency): string => ($currency === 'NGN' ? intdiv($minor, 100) : $minor).' '.$currency;
        $payment->getOrder()->addStatusHistory(new OrderStatusHistory($payment->getOrder()->getStatus(), sprintf(
            'FeexPay reports a payment of %s instead of %s. Check it with FeexPay before shipping.',
            $amount($notification->amountMinor, $notification->currency), $amount($payment->getChargedMinor(), $payment->getCurrency()),
        )));
        $this->entityManager->flush();
    }

    /**
     * Two attempts of one cart can both be paid when the customer retried before the first had a final status.
     * A later, separate purchase with the same cart is not a duplicate: the attempts must have overlapped.
     */
    private function orderAlreadyPaidForTheSameCart(Payment $payment, bool $late): ?string
    {
        if ($payment->getCheckoutCartId() === null) return null;
        $connection = $this->entityManager->getConnection();
        // Serializes two confirmations of the same cart; the locking read below then sees the first one.
        $connection->executeQuery('SELECT id FROM shopping_cart WHERE id = ? FOR UPDATE', [$payment->getCheckoutCartId()]);
        $createdAt = $payment->getCreatedAt()->format('Y-m-d H:i:s');
        $number = $connection->fetchOne(
            'SELECT o.order_number FROM payment p JOIN customer_order o ON o.id = p.order_id'
            .' WHERE p.checkout_cart_id = ? AND p.id <> ? AND p.status = ? AND o.status <> ?'
            .' AND ((? = 1 AND p.created_at >= ?) OR (p.created_at <= ? AND EXISTS ('
            .'SELECT 1 FROM order_status_history h WHERE h.order_id = o.id AND h.status = ? AND h.created_at >= ?)))'
            .' LIMIT 1 FOR SHARE',
            [$payment->getCheckoutCartId(), $payment->getId(), 'paid', 'paid_refund_due', $late ? 1 : 0, $createdAt, $createdAt, 'paid_stock_review', $createdAt],
        );

        return $number === false ? null : (string) $number;
    }
}
