<?php

namespace App\Payment\Dto;

final readonly class PaymentInitiationRequest
{
    public function __construct(
        public string $orderId,
        public string $orderNumber,
        public int $amountMinor,
        public string $currency,
        public string $customerEmail,
        public string $returnUrl,
        public string $idempotencyKey,
    ) {
    }
}
