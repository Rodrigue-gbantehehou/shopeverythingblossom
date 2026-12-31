<?php

namespace App\Service;

use App\Entity\Payment;
use App\Payment\Dto\PaymentInitiationRequest;
use App\Payment\FeexPayCatalog;
use App\Payment\FeexPayProviderDefinition;
use App\Payment\FeexPayRequestException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Sends FeexPay requests once the order is committed, then follows them until a final status.
 * The order is always saved first: a customer can never be charged for an order that does not exist.
 */
final class FeexPayPaymentService
{
    /** After this delay, a request that FeexPay still answers with 5xx is closed as failed. */
    private const SERVER_ERROR_GRACE_SECONDS = 60;
    /** The page polls every 3 seconds; several open tabs must not multiply the calls to FeexPay. */
    private const STATUS_INTERVAL_SECONDS = 2;
    private const REPLAY_INTERVAL_SECONDS = 10;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly FeexPayProviderDefinition $gateway,
        private readonly CommerceSettingsService $commerce,
        private readonly PaymentWebhookProcessor $processor,
        private readonly PaymentReservationService $reservations,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(APP_FRONTEND_URL)%')]
        private readonly string $frontendUrl,
    ) {
    }

    /** Brings the stored payment up to date and returns its current state. The one-time code only lives during this call. */
    public function refresh(string $paymentId, #[\SensitiveParameter] ?string $code = null): ?Payment
    {
        $payment = $this->reload($paymentId);
        if (!$payment instanceof Payment || $payment->getProvider() !== FeexPayProviderDefinition::CODE) return $payment;
        $overdue = $payment->getExpiresAt() !== null && $payment->getExpiresAt() <= new \DateTimeImmutable();

        if ($payment->getProviderReference() === null) {
            if ($payment->getStatus() === 'pending' && !$overdue) $this->submit($payment, $code);
        } elseif (in_array($payment->getStatus(), ['pending', 'expired'], true)) {
            $this->readStatus($payment);
        }

        $payment = $this->reload($paymentId);
        if ($overdue && $payment instanceof Payment && $payment->getStatus() === 'pending') {
            $this->reservations->expire($payment);
            $payment = $this->reload($paymentId);
        }

        return $payment;
    }

    /**
     * Lets the customer retry at once after cancelling on the phone: the operator reports it minutes later, if at all.
     * FeexPay is read again first, and the attempt is only marked on a fresh "pending" answer.
     */
    public function abandon(string $paymentId): ?Payment
    {
        $payment = $this->reload($paymentId);
        if (!$payment instanceof Payment || $payment->getStatus() !== 'pending' || $payment->getProviderReference() === null) return $payment;
        $answered = $this->readStatus($payment, force: true);
        $payment = $this->reload($paymentId);
        if ($answered && $payment instanceof Payment && $payment->getStatus() === 'pending') {
            $this->reservations->markAbandoned($payment);
            $payment = $this->reload($paymentId);
        }

        return $payment;
    }

    /** Reads the recent attempts of a cart again before a new one. Returns true if one of them was paid meanwhile. */
    public function hasLatePayment(string $cartId): bool
    {
        $ids = $this->entityManager->getRepository(Payment::class)->createQueryBuilder('payment')->select('payment.id')
            ->andWhere('payment.provider = :provider')->andWhere('payment.checkoutCartId = :cart')
            ->andWhere('payment.providerReference IS NOT NULL')->andWhere('payment.status IN (:open)')->andWhere('payment.createdAt >= :since')
            ->setParameter('provider', FeexPayProviderDefinition::CODE)->setParameter('cart', $cartId)
            ->setParameter('open', ['pending', 'expired'])->setParameter('since', new \DateTimeImmutable('-3 hours'))
            ->orderBy('payment.createdAt', 'DESC')->setMaxResults(3)->getQuery()->getSingleColumnResult();
        $paid = false;
        foreach ($ids as $id) $paid = $this->refresh((string) $id)?->getStatus() === 'paid' || $paid;

        return $paid;
    }

    /**
     * Reads every open attempt of an order again before a new one.
     * Returns false if FeexPay could not be read: it is then unknown whether the customer already paid.
     */
    public function recheckOrder(string $orderId): bool
    {
        $ids = $this->entityManager->getRepository(Payment::class)->createQueryBuilder('payment')->select('payment.id')
            ->andWhere('payment.provider = :provider')->andWhere('payment.order = :order')
            ->andWhere('payment.providerReference IS NOT NULL')->andWhere('payment.status IN (:open)')
            ->setParameter('provider', FeexPayProviderDefinition::CODE)->setParameter('order', $orderId)->setParameter('open', ['pending', 'expired'])
            ->orderBy('payment.createdAt', 'DESC')->setMaxResults(5)->getQuery()->getSingleColumnResult();
        $read = true;
        foreach ($ids as $id) {
            $payment = $this->reload((string) $id);
            if ($payment instanceof Payment) $read = $this->readStatus($payment, force: true) && $read;
        }
        $this->entityManager->clear();

        return $read;
    }

    /** For the scheduled command: catches payments whose page was closed and whose webhook was lost. */
    public function reconcile(): int
    {
        $ids = $this->entityManager->getRepository(Payment::class)->createQueryBuilder('payment')->select('payment.id')
            ->andWhere('payment.provider = :provider')->andWhere('payment.providerReference IS NOT NULL')
            ->andWhere('payment.status = :pending OR (payment.status = :expired AND payment.createdAt >= :since)')
            ->setParameter('provider', FeexPayProviderDefinition::CODE)->setParameter('pending', 'pending')
            ->setParameter('expired', 'expired')->setParameter('since', new \DateTimeImmutable('-3 hours'))
            ->orderBy('payment.createdAt', 'ASC')->setMaxResults(50)->getQuery()->getSingleColumnResult();
        foreach ($ids as $id) $this->refresh((string) $id);

        return count($ids);
    }

    private function submit(Payment $payment, #[\SensitiveParameter] ?string $code): void
    {
        // The code is not stored, so this request cannot be repeated: a lost answer is settled by the webhook or by the expiry.
        if ($code === null && (FeexPayCatalog::network($payment->getChannel())['flow'] ?? null) === FeexPayCatalog::CODE) return;
        if (!$this->claim($payment, self::REPLAY_INTERVAL_SECONDS)) return;
        $order = $payment->getOrder();
        $address = $order->getAddresses()->first() ?: null;

        try {
            $result = $this->gateway->initiate(new PaymentInitiationRequest(
                $order->getId(), $order->getOrderNumber(), $payment->getAmountMinor(), $payment->getCurrency(),
                $order->getEmail(), $this->returnUrl($order->getLocale()), $payment->getId(),
                payerPhone: $payment->getPayerPhone(), channel: $payment->getChannel(), payerName: $address?->getRecipientName(),
                city: $address?->getCity(), postalCode: $address?->getPostalCode(), countryCode: $address?->getCountryCode(),
                code: $code,
                bankCode: isset($payment->getBankDetails()['bankCode']) ? (string) $payment->getBankDetails()['bankCode'] : null,
            ), $this->commerce->credentialsForProvider(FeexPayProviderDefinition::CODE));
        } catch (FeexPayRequestException $exception) {
            $age = time() - $payment->getCreatedAt()->getTimestamp();
            if ($exception->definitive || ($exception->serverError && $age >= self::SERVER_ERROR_GRACE_SECONDS)) {
                $this->reservations->failUnsent($payment, $exception->failureCode, $exception->detail);
            }
            return;
        } catch (\Throwable $exception) {
            // Nothing was sent: the configuration or the stored data is unusable.
            $this->logger->error('FeexPay payment could not be prepared.', ['payment_id' => $payment->getId(), 'exception' => $exception]);
            $this->reservations->failUnsent($payment, 'provider_unavailable');
            return;
        }

        // A webhook may already have stored the reference while the request was in progress.
        $this->entityManager->getConnection()->executeStatement(
            'UPDATE payment SET provider_reference = ?, redirect_url = ?, expires_at = COALESCE(?, expires_at), bank_details = COALESCE(?, bank_details) WHERE id = ? AND provider_reference IS NULL',
            [$result->providerReference, $result->redirectUrl, $result->expiresAt?->format('Y-m-d H:i:s'), $result->mode === 'bank_transfer' ? json_encode($result->clientPayload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : null, $payment->getId()],
        );
    }

    /** No query string: FeexPay appends its own "?ref=...&status=...", which is never trusted. */
    private function returnUrl(string $locale): string
    {
        return rtrim($this->frontendUrl, '/').'/'.$locale.'/checkout';
    }

    private function readStatus(Payment $payment, bool $force = false): bool
    {
        if (!$force && !$this->claim($payment, self::STATUS_INTERVAL_SECONDS)) return false;
        try {
            $this->processor->apply(FeexPayProviderDefinition::CODE, $this->gateway->verifyTransaction(
                (string) $payment->getProviderReference(),
                $payment->getOrder()->getId(),
                $this->commerce->credentialsForProvider(FeexPayProviderDefinition::CODE),
            ));

            return true;
        } catch (\Throwable $exception) {
            // An unreadable or inconsistent answer never changes the order; it stays pending and is logged.
            $this->logger->warning('FeexPay status could not be applied.', ['payment_id' => $payment->getId(), 'exception' => $exception]);

            return false;
        }
    }

    private function claim(Payment $payment, int $interval): bool
    {
        $now = new \DateTimeImmutable();

        return $this->entityManager->getConnection()->executeStatement(
            'UPDATE payment SET last_checked_at = ? WHERE id = ? AND (last_checked_at IS NULL OR last_checked_at <= ?)',
            [$now->format('Y-m-d H:i:s'), $payment->getId(), $now->modify(sprintf('-%d seconds', $interval))->format('Y-m-d H:i:s')],
        ) === 1;
    }

    private function reload(string $paymentId): ?Payment
    {
        // The rows are also changed by direct SQL and by webhooks, so never answer from the identity map.
        $this->entityManager->clear();

        return $this->entityManager->find(Payment::class, $paymentId);
    }
}
