<?php

namespace App\Payment\Dto;

final readonly class VerifiedPaymentNotification
{
    public function __construct(
        public string $eventId,
        public string $transactionReference,
        public string $orderId,
        public int $amountMinor,
        /** Null when the provider does not give it, which is never accepted for a success. */
        public ?string $currency,
        public string $status,
        public ?string $failureCode = null,
    ) {
        if (!in_array($status, ['succeeded', 'failed', 'pending'], true)) {
            throw new \InvalidArgumentException('Unsupported verified payment status.');
        }
    }
}
