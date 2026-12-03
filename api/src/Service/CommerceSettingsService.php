<?php

namespace App\Service;

use App\Entity\SiteSetting;
use Doctrine\ORM\EntityManagerInterface;
use App\Payment\PaymentProviderRegistry;
use App\Entity\SalesMarket;
use App\Repository\SalesMarketRepository;

/** Typed boundary for editable commerce settings and write-only merchant credentials. */
final class CommerceSettingsService
{
    private const SETTINGS_KEY = 'commerce.settings';
    private const CREDENTIALS_KEY = 'commerce.payment_credentials';
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SalesMarketRepository $markets,
        private readonly PaymentProviderRegistry $providers,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%env(string:COMMERCE_SETTINGS_ENCRYPTION_KEY)%')]
        private readonly string $encryptionKey,
    ) {
    }

    /** @return array<string, mixed> */
    public function adminSettings(string $locale = 'en'): array
    {
        $stored = $this->read(self::SETTINGS_KEY);
        $credentials = $this->read(self::CREDENTIALS_KEY);
        $providers = [];
        foreach (array_keys($this->providers->all()) as $provider) {
            $entry = is_array($stored['providers'][$provider] ?? null) ? $stored['providers'][$provider] : [];
            $fields = is_array($entry['fields'] ?? null) ? $entry['fields'] : [];
            $encrypted = is_array($credentials[$provider] ?? null) ? $credentials[$provider] : [];
            $providerSettings = ['enabled' => (bool) ($entry['enabled'] ?? false)];
            foreach ($this->providers->get($provider)?->configurationFields() ?? [] as $field) {
                if ($field['secret']) {
                    $configuredKey = $field['configuredKey'] ?? ($field['key'] . 'Configured');
                    $providerSettings[$configuredKey] = $this->canDecrypt() && isset($encrypted[$field['key']]);
                } else {
                    $providerSettings[$field['key']] = $fields[$field['key']] ?? '';
                }
            }
            $providers[$provider] = $providerSettings;
        }

        $storedShipping = is_array($stored['shipping'] ?? null) ? $stored['shipping'] : [];
        $policies = is_array($stored['policies'] ?? null) ? $stored['policies'] : [];
        $legacyPolicy = $stored['refundCancellationPolicy'] ?? [];
        $normalizedMethods = array_values(array_filter($storedShipping['methods'] ?? [], 'is_array'));
        $normalizedMethods = array_map(static function (array $method): array {
            if (!isset($method['nameEn']) && is_array($method['label'] ?? null)) $method['nameEn'] = $method['label']['en'] ?? '';
            if (!isset($method['nameFr']) && is_array($method['label'] ?? null)) $method['nameFr'] = $method['label']['fr'] ?? '';
            unset($method['label']);
            $method['deliveryEstimateEn'] ??= null;
            $method['deliveryEstimateFr'] ??= null;
            $method['marketIds'] = array_values($method['marketIds'] ?? []);
            return $method;
        }, $normalizedMethods);
        return [
            'checkoutEnabled' => (bool) ($stored['checkoutEnabled'] ?? false),
            'shipping' => ['methods' => $normalizedMethods],
            'policies' => [
                'cancellation' => $this->localizedText($policies['cancellation'] ?? $legacyPolicy),
                'refund' => $this->localizedText($policies['refund'] ?? $legacyPolicy),
            ],
            'providers' => $providers,
            'supportedProviders' => $this->providers->metadata(),
            'markets' => array_map(static function (SalesMarket $market) use ($locale): array {
                $countryName = \Locale::getDisplayRegion('und_' . $market->getCountryCode(), $locale);
                return ['id' => $market->getId(), 'countryCode' => $market->getCountryCode(), 'countryName' => $countryName === '' ? $market->getCountryCode() : $countryName, 'currency' => $market->getCurrency(), 'active' => $market->isActive()];
            }, $this->markets->findAllMarkets()),
        ];
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    public function saveAdminSettings(array $input): array
    {
        $current = $this->adminSettings();
        $shippingInput = is_array($input['shipping'] ?? null) ? $input['shipping'] : [];
        $methods = $shippingInput['methods'] ?? $current['shipping']['methods'];
        if (!is_array($methods) || count($methods) > 100) {
            throw new \InvalidArgumentException('Shipping methods must be an array with at most 100 entries.');
        }
        $methodCodes = [];
        foreach ($methods as $index => $method) {
            if (!is_array($method)
                || !is_string($method['code'] ?? null) || !preg_match('/^[a-z0-9_-]{1,80}$/', $method['code'])
                || !is_string($method['nameEn'] ?? null) || trim($method['nameEn']) === ''
                || !is_string($method['nameFr'] ?? null) || trim($method['nameFr']) === ''
                || !is_array($method['marketIds'] ?? null) || $method['marketIds'] === []
                || !in_array($method['pricing'] ?? null, ['flat_rate', 'free'], true)
                || (($method['pricing'] ?? null) === 'flat_rate' && (!is_string($method['currency'] ?? null) || !preg_match('/^[A-Z]{3}$/', $method['currency'])))
                || (($method['pricing'] ?? null) === 'flat_rate' && (!is_int($method['amountMinor'] ?? null) || $method['amountMinor'] < 0))
                || (($method['pricing'] ?? null) === 'free' && !in_array($method['amountMinor'] ?? 0, [0, null], true))
                || !is_bool($method['active'] ?? null)) {
                throw new \InvalidArgumentException(sprintf('Shipping method at index %d is invalid.', $index));
            }
            if (isset($methodCodes[$method['code']])) {
                throw new \InvalidArgumentException(sprintf('Shipping method code "%s" is duplicated.', $method['code']));
            }
            $methodCodes[$method['code']] = true;
            $marketIds = array_values(array_unique(array_map('strtolower', array_filter($method['marketIds'], 'is_string'))));
            if (count($marketIds) !== count($method['marketIds'])) {
                throw new \InvalidArgumentException(sprintf('Shipping method at index %d contains invalid market references.', $index));
            }
            foreach ($marketIds as $marketId) {
                if (!preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/', $marketId)) {
                    throw new \InvalidArgumentException(sprintf('Shipping method at index %d contains an invalid market ID.', $index));
                }
                $market = $this->markets->find($marketId);
                if (!$market instanceof SalesMarket
                    || (($method['active'] === true) && !$market->isActive())
                    || (($method['pricing'] === 'flat_rate') && $market->getCurrency() !== $method['currency'])) {
                    throw new \InvalidArgumentException(sprintf('Shipping method at index %d must reference active configured markets whose currency matches.', $index));
                }
            }
            $methods[$index]['marketIds'] = $marketIds;
            $methods[$index]['deliveryEstimateEn'] = is_string($method['deliveryEstimateEn'] ?? null) ? mb_substr($method['deliveryEstimateEn'], 0, 180) : null;
            $methods[$index]['deliveryEstimateFr'] = is_string($method['deliveryEstimateFr'] ?? null) ? mb_substr($method['deliveryEstimateFr'], 0, 180) : null;
            if ($method['pricing'] === 'free') { $methods[$index]['amountMinor'] = 0; $methods[$index]['currency'] = null; }
        }

        $policies = $input['policies'] ?? $current['policies'];
        if (!is_array($policies)) throw new \InvalidArgumentException('Policies must be an object.');
        foreach (['cancellation', 'refund'] as $policyKey) {
            $policy = $policies[$policyKey] ?? $current['policies'][$policyKey];
            if (!is_array($policy) || !is_string($policy['en'] ?? null) || !is_string($policy['fr'] ?? null)
                || mb_strlen($policy['en']) > 12000 || mb_strlen($policy['fr']) > 12000) {
                throw new \InvalidArgumentException(sprintf('Policy "%s" must contain English and French text of at most 12000 characters.', $policyKey));
            }
            $policies[$policyKey] = $this->localizedText($policy);
        }

        if (isset($input['checkoutEnabled']) && !is_bool($input['checkoutEnabled'])) throw new \InvalidArgumentException('checkoutEnabled must be a boolean.');
        $settings = $this->read(self::SETTINGS_KEY);
        $settings['checkoutEnabled'] = (bool) ($input['checkoutEnabled'] ?? $current['checkoutEnabled']);
        $settings['shipping'] = ['methods' => array_values($methods)];
        $settings['policies'] = $policies;
        $providerInput = $input['providers'] ?? [];
        if (!is_array($providerInput)) {
            throw new \InvalidArgumentException('Providers must be an object.');
        }

        $credentials = $this->read(self::CREDENTIALS_KEY);
        foreach (array_keys($this->providers->all()) as $provider) {
            $incoming = $providerInput[$provider] ?? [];
            if (!is_array($incoming)) {
                throw new \InvalidArgumentException(sprintf('Provider %s configuration must be an object.', $provider));
            }
            if (isset($incoming['enabled']) && !is_bool($incoming['enabled'])) throw new \InvalidArgumentException(sprintf('Provider %s enabled flag must be a boolean.', $provider));
            $existing = is_array($settings['providers'][$provider] ?? null) ? $settings['providers'][$provider] : [];
            $providerFields = is_array($existing['fields'] ?? null) ? $existing['fields'] : [];
            $settings['providers'][$provider] = ['enabled' => (bool) ($incoming['enabled'] ?? $existing['enabled'] ?? false), 'fields' => $providerFields];
            $secrets = is_array($credentials[$provider] ?? null) ? $credentials[$provider] : [];
            foreach ($this->providers->get($provider)?->configurationFields() ?? [] as $field) {
                $fieldId = $field['key'];
                if ($field['secret']) {
                    $clearFlag = match ($fieldId) { 'secretKey' => 'clearSecret', 'webhookSecret' => 'clearWebhookSecret', default => 'clear' . ucfirst($fieldId) };
                    $clearFields = is_array($incoming['clearFields'] ?? null) ? $incoming['clearFields'] : [];
                    if (($incoming[$clearFlag] ?? false) === true || in_array($fieldId, $clearFields, true)) unset($secrets[$fieldId]);
                    if (isset($incoming[$fieldId]) && (!is_string($incoming[$fieldId]) || mb_strlen($incoming[$fieldId]) > 4096)) {
                        throw new \InvalidArgumentException(sprintf('Provider secret field "%s" is invalid.', $fieldId));
                    }
                    if (isset($incoming[$fieldId]) && $incoming[$fieldId] !== '') {
                        $secrets[$fieldId] = $this->encrypt($incoming[$fieldId]);
                    }
                } elseif (isset($incoming[$fieldId])) {
                    if (!is_string($incoming[$fieldId]) || mb_strlen($incoming[$fieldId]) > 2000) throw new \InvalidArgumentException(sprintf('Provider field "%s" is invalid.', $fieldId));
                    $settings['providers'][$provider]['fields'][$fieldId] = trim($incoming[$fieldId]);
                }
            }
            $credentials[$provider] = $secrets;
        }

        $this->write(self::SETTINGS_KEY, $settings, false);
        $this->write(self::CREDENTIALS_KEY, $credentials, false);
        $this->entityManager->flush();

        return $this->adminSettings();
    }

    /** Safe public-facing payment configuration. */
    public function publicPaymentOptions(): array
    {
        $settings = $this->adminSettings();
        $options = [];
        foreach (array_keys($this->providers->all()) as $provider) {
            $entry = $settings['providers'][$provider];
            $adapter = $this->providers->gateway($provider);
            $credentials = $this->credentialsForProvider($provider);
            $requiredConfigured = $adapter !== null && array_filter($adapter->configurationFields(), static fn (array $field): bool => $field['required'] && !isset($credentials[$field['key']])) === [];
            if ($adapter !== null && $requiredConfigured && $adapter->supportsVerifiedCheckout() && $entry['enabled']) {
                $options[] = ['code' => $provider, 'publicKey' => $entry['publicKey'] ?? ''];
            }
        }
        return $options;
    }

    /** @return list<array{id: string, label: string, fields: list<array{id: string, label: string, secret: bool, required: bool}>, checkoutSupported: bool}> */
    public function supportedProviders(): array { return $this->providers->metadata(); }

    /** Decrypt only for a backend provider adapter; this method must never be called from a controller serializer. @return array<string, string> */
    public function credentialsForProvider(string $provider): array
    {
        $adapter = $this->providers->get($provider);
        if ($adapter === null || !$this->canDecrypt()) return [];
        $all = $this->read(self::CREDENTIALS_KEY);
        $stored = is_array($all[$provider] ?? null) ? $all[$provider] : [];
        $plain = [];
        foreach ($adapter->configurationFields() as $field) {
            if ($field['secret'] && isset($stored[$field['key']])) {
                $plain[$field['key']] = $this->decrypt((string) $stored[$field['key']]);
            }
        }
        $settings = $this->read(self::SETTINGS_KEY);
        $publicFields = $settings['providers'][$provider]['fields'] ?? [];
        foreach ($adapter->configurationFields() as $field) {
            if (!$field['secret'] && isset($publicFields[$field['key']])) $plain[$field['key']] = (string) $publicFields[$field['key']];
        }
        return $plain;
    }

    /** @return list<string> */
    public function checkoutBlockers(?string $marketId = null): array
    {
        $settings = $this->adminSettings();
        $activeMethods = array_filter($settings['shipping']['methods'], static fn (array $method): bool => ($method['active'] ?? false) === true);
        $blockers = [];
        if ($settings['checkoutEnabled'] !== true) $blockers[] = 'checkout_disabled_by_owner';
        if ($activeMethods === []) $blockers[] = 'shipping_methods_missing';
        elseif (array_filter($activeMethods, static fn (array $method): bool => (($method['pricing'] ?? null) === 'flat_rate' && (!isset($method['amountMinor'], $method['currency']) || $method['amountMinor'] < 0)) || !isset($method['marketIds']) || $method['marketIds'] === []) !== []) $blockers[] = 'shipping_configuration_incomplete';
        elseif ($marketId !== null && count(array_filter($activeMethods, static fn (array $method): bool => in_array(strtolower($marketId), $method['marketIds'], true))) === 0) $blockers[] = 'shipping_method_unavailable_for_market';
        elseif ($marketId !== null && count(array_filter($activeMethods, static fn (array $method): bool => in_array(strtolower($marketId), $method['marketIds'], true))) > 1) $blockers[] = 'shipping_method_selection_required';
        elseif ($marketId === null) $blockers[] = 'checkout_market_required';
        if ($this->publicPaymentOptions() === []) $blockers[] = 'payment_provider_credentials_missing';
        // Kept closed until a verified provider adapter and idempotent webhook handler are registered.
        $blockers[] = 'server_side_payment_verification_missing';
        return $blockers;
    }

    /** @return array<string, mixed> */
    public function publicCheckoutSettings(): array
    {
        $settings = $this->adminSettings();
        $methods = array_values(array_map(static fn (array $method): array => [
            'code' => $method['code'],
            'nameEn' => $method['nameEn'],
            'nameFr' => $method['nameFr'],
            'marketIds' => $method['marketIds'],
            'pricing' => $method['pricing'],
            'currency' => $method['currency'],
            'amountMinor' => $method['amountMinor'],
            'deliveryEstimateEn' => $method['deliveryEstimateEn'] ?? null,
            'deliveryEstimateFr' => $method['deliveryEstimateFr'] ?? null,
        ], array_filter($settings['shipping']['methods'], static fn (array $method): bool => ($method['active'] ?? false) === true)));
        $options = $this->publicPaymentOptions();
        return [
            'checkoutEnabled' => $settings['checkoutEnabled'],
            'available' => false,
            'shipping' => ['methods' => $methods],
            'paymentMethods' => array_map(static fn (array $item): array => ['code' => $item['code'], 'publicKey' => $item['publicKey']], $options),
            'policies' => $settings['policies'],
            'blockers' => $this->checkoutBlockers(),
        ];
    }

    /** @return array{configured: bool, pricing: string, amountMinor: ?int, currency: ?string, methods: list<array<string, mixed>>} */
    public function shippingQuote(?string $marketId): array
    {
        $market = $marketId === null ? null : $this->markets->find(strtolower($marketId));
        $methods = $market instanceof SalesMarket ? array_values(array_filter($this->publicCheckoutSettings()['shipping']['methods'], static fn (array $method): bool => in_array($market->getId(), $method['marketIds'], true))) : [];
        $single = count($methods) === 1 ? $methods[0] : null;
        return [
            'configured' => $single !== null,
            'pricing' => $single['pricing'] ?? 'flat_rate',
            'amountMinor' => $single['amountMinor'] ?? null,
            'currency' => ($single['pricing'] ?? null) === 'free' ? ($market instanceof SalesMarket ? $market->getCurrency() : null) : ($single['currency'] ?? null),
            'methods' => $methods,
        ];
    }

    /** @return array<string, mixed> */
    private function read(string $key): array
    {
        $setting = $this->entityManager->getRepository(SiteSetting::class)->findOneBy(['key' => $key]);
        $value = $setting?->getValue();
        return is_array($value) ? $value : [];
    }

    /** @param array<string, mixed> $value */
    private function write(string $key, array $value, bool $flush = true): void
    {
        $repository = $this->entityManager->getRepository(SiteSetting::class);
        $setting = $repository->findOneBy(['key' => $key]);
        if (!$setting instanceof SiteSetting) {
            $setting = new SiteSetting($key, $value);
            $this->entityManager->persist($setting);
        } else {
            $setting->setValue($value);
        }
        if ($flush) $this->entityManager->flush();
    }

    /** @param mixed $text @return array{en: string, fr: string} */
    private function localizedText(mixed $text): array
    {
        if (!is_array($text)) return ['en' => '', 'fr' => ''];
        return ['en' => (string) ($text['en'] ?? ''), 'fr' => (string) ($text['fr'] ?? '')];
    }

    private function canDecrypt(): bool
    {
        $key = base64_decode($this->encryptionKey, true);
        return is_string($key) && strlen($key) === 32 && function_exists('openssl_encrypt');
    }

    private function encrypt(string $plaintext): string
    {
        if (!$this->canDecrypt()) {
            throw new \RuntimeException('COMMERCE_SETTINGS_ENCRYPTION_KEY must be configured as base64-encoded 32-byte key before saving merchant credentials.');
        }
        $key = base64_decode($this->encryptionKey, true);
        $nonce = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);
        if (!is_string($ciphertext)) throw new \RuntimeException('Merchant credential encryption failed.');
        return base64_encode($nonce . $tag . $ciphertext);
    }

    private function decrypt(string $encoded): string
    {
        if (!$this->canDecrypt()) throw new \RuntimeException('Commerce credential decryption key is unavailable.');
        $payload = base64_decode($encoded, true);
        if (!is_string($payload) || strlen($payload) < 29) throw new \RuntimeException('Stored commerce credential is invalid.');
        $key = base64_decode($this->encryptionKey, true);
        $plaintext = openssl_decrypt(substr($payload, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($payload, 0, 12), substr($payload, 12, 16));
        if (!is_string($plaintext)) throw new \RuntimeException('Stored commerce credential could not be decrypted.');
        return $plaintext;
    }
}
