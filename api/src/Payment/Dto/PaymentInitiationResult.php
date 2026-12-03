<?php

namespace App\Payment\Dto;

final readonly class PaymentInitiationResult
{
    /** @param array<string, scalar|null> $clientPayload */
    public function __construct(
        public string $mode,
        public ?string $redirectUrl = null,
        public array $clientPayload = [],
        public ?string $providerReference = null,
    ) {
        if (!in_array($mode, ['redirect', 'client_widget'], true)
            || ($mode === 'redirect' && filter_var($redirectUrl, FILTER_VALIDATE_URL) === false)
            || ($mode === 'client_widget' && $clientPayload === [])) {
            throw new \InvalidArgumentException('Payment initiation result must contain a safe redirect or client widget payload.');
        }
    }
}
