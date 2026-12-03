<?php

namespace App\Payment;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('app.payment_provider')]
final class KkiapayProviderDefinition extends ProviderDefinition
{
    public function code(): string { return 'kkiapay'; }
    public function label(): string { return 'Kkiapay'; }

    public function configurationFields(): array
    {
        return [
            ['key' => 'publicKey', 'type' => 'text', 'label' => ['en' => 'Public key', 'fr' => 'Clé publique'], 'secret' => false, 'required' => true],
            ['key' => 'privateKey', 'type' => 'password', 'label' => ['en' => 'Private key', 'fr' => 'Clé privée'], 'secret' => true, 'required' => true, 'configuredKey' => 'privateKeyConfigured'],
            ['key' => 'secretKey', 'type' => 'password', 'label' => ['en' => 'Secret key', 'fr' => 'Clé secrète'], 'secret' => true, 'required' => true, 'configuredKey' => 'secretConfigured'],
            ['key' => 'webhookSecret', 'type' => 'password', 'label' => ['en' => 'Webhook signing secret', 'fr' => 'Secret de signature du webhook'], 'secret' => true, 'required' => true, 'configuredKey' => 'webhookSecretConfigured'],
        ];
    }
}
