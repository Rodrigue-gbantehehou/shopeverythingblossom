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
        public ?\DateTimeImmutable $expiresAt = null,
    ) {
        if (!in_array($mode, ['redirect', 'client_widget', 'mobile_money', 'bank_transfer'], true)
            || ($mode === 'redirect' && filter_var($redirectUrl, FILTER_VALIDATE_URL) === false)
            || ($mode === 'client_widget' && $clientPayload === [])
            || ($mode === 'bank_transfer' && ($clientPayload === [] || $expiresAt === null))
            || (in_array($mode, ['mobile_money', 'bank_transfer'], true) && ($providerReference ?? '') === '')) {
            throw new \InvalidArgumentException('Payment initiation result must contain a safe redirect, client widget payload or mobile money reference.');
        }
    }
}
