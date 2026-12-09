<?php

namespace App\Payment;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final class PaymentProviderRegistry
{
    /** @var array<string, PaymentProviderAdapterInterface> */
    private array $providers = [];

    /** @param iterable<PaymentProviderAdapterInterface> $providers */
    public function __construct(#[AutowireIterator('app.payment_provider')] iterable $providers)
    {
        foreach ($providers as $provider) {
            $code = $provider->code();
            if (!preg_match('/^[a-z][a-z0-9_-]{1,79}$/', $code) || isset($this->providers[$code])) {
                throw new \LogicException(sprintf('Payment provider code "%s" is invalid or duplicated.', $code));
            }
            $this->providers[$code] = $provider;
        }
    }

    public function get(string $code): ?PaymentProviderAdapterInterface
    {
        return $this->providers[$code] ?? null;
    }

    public function gateway(string $code): ?PaymentGatewayInterface
    {
        $provider = $this->get($code);
        return $provider instanceof PaymentGatewayInterface ? $provider : null;
    }

    /** @return array<string, PaymentProviderAdapterInterface> */
    public function all(): array
    {
        return $this->providers;
    }

    /** @return list<array{id: string, label: string, fields: list<array{id: string, type: string, label: array{en: string, fr: string}, secret: bool, required: bool, configuredKey?: string, default?: string|bool}>, checkoutSupported: bool}> */
    public function metadata(): array
    {
        return array_values(array_map(static fn (PaymentProviderAdapterInterface $provider): array => [
            'id' => $provider->code(),
            'label' => $provider->label(),
            'fields' => array_map(static fn (array $field): array => [
                'id' => $field['key'],
                'type' => $field['type'],
                'label' => $field['label'],
                'secret' => $field['secret'],
                'required' => $field['required'],
                ...(isset($field['configuredKey']) ? ['configuredKey' => $field['configuredKey']] : []),
                ...(array_key_exists('default', $field) ? ['default' => $field['default']] : []),
            ], $provider->configurationFields()),
            'checkoutSupported' => $provider->supportsVerifiedCheckout(),
        ], $this->providers));
    }
}
