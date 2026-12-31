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
        public ?string $payerPhone = null,
        public ?string $channel = null,
        public ?string $payerName = null,
        public ?string $city = null,
        public ?string $postalCode = null,
        public ?string $countryCode = null,
        public ?string $bankCode = null,
        /** One-time code typed by the customer. Never stored or logged. */
        #[\SensitiveParameter]
        public ?string $code = null,
    ) {
    }
}
