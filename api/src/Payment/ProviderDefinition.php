<?php

namespace App\Payment;

abstract class ProviderDefinition implements PaymentProviderAdapterInterface
{
    public function configurationFields(): array
    {
        return [
            ['key' => 'publicKey', 'type' => 'text', 'label' => ['en' => 'Public key', 'fr' => 'Clé publique'], 'secret' => false, 'required' => true],
            ['key' => 'secretKey', 'type' => 'password', 'label' => ['en' => 'Secret key', 'fr' => 'Clé secrète'], 'secret' => true, 'required' => true, 'configuredKey' => 'secretConfigured'],
            ['key' => 'webhookSecret', 'type' => 'password', 'label' => ['en' => 'Webhook signing secret', 'fr' => 'Secret de signature du webhook'], 'secret' => true, 'required' => true, 'configuredKey' => 'webhookSecretConfigured'],
        ];
    }

    public function supportsVerifiedCheckout(): bool { return false; }
}
