<?php

namespace App\Service;

use App\Entity\CustomerOrder;
use App\Entity\Payment;
use App\Entity\PaymentWebhookReceipt;
use App\Entity\OrderStatusHistory;
use App\Exception\PaymentWebhookException;
use App\Payment\Dto\VerifiedPaymentNotification;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

/** Applies only provider-verified webhook notifications and makes event replay idempotent. */
final class PaymentWebhookProcessor
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PaymentReservationService $reservations,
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
            || !preg_match('/^[A-Z]{3}$/', strtoupper($notification->currency))) {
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
            if ($payment->getAmountMinor() !== $notification->amountMinor
                || strtoupper($payment->getCurrency()) !== strtoupper($notification->currency)
                || $payment->getAmountMinor() !== $order->getTotalMinor()
                || strtoupper($payment->getCurrency()) !== strtoupper($order->getCurrency())) {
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
                $payment->setStatus('paid');
                $orderStatus = in_array($previousStatus, ['expired', 'failed'], true) ? 'paid_stock_review' : 'processing';
                if ($orderStatus === 'paid_stock_review') $this->reservations->settleAfterExpiry($order);
                else $this->reservations->settle($order);
                $order->setStatus($orderStatus)->addStatusHistory(new OrderStatusHistory($orderStatus, 'Payment verified by provider webhook.'));
            } elseif ($notification->status === 'failed' && $previousStatus === 'pending') {
                $payment->setStatus('failed');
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
}
