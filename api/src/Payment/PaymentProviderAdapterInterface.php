<?php

namespace App\Payment;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('app.payment_provider')]
interface PaymentProviderAdapterInterface
{
    public function code(): string;
    public function label(): string;

    /** @return list<array{key: string, type: string, label: array{en: string, fr: string}, secret: bool, required: bool, configuredKey?: string, default?: string|bool}> */
    public function configurationFields(): array;

    /** This is false until the adapter implements server verification and signed, idempotent webhooks. */
    public function supportsVerifiedCheckout(): bool;
}
