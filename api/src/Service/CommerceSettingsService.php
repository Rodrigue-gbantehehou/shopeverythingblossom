<?php

namespace App\Service;

use App\Entity\Payment;
use App\Entity\SiteSetting;
use Doctrine\ORM\EntityManagerInterface;
use App\Payment\FeexPayCatalog;
use App\Payment\FeexPayProviderDefinition;
use App\Payment\PaymentProviderRegistry;

/** Typed boundary for editable commerce settings and write-only merchant credentials. */
final class CommerceSettingsService
{
    private const SETTINGS_KEY = 'commerce.settings';
    private const CREDENTIALS_KEY = 'commerce.payment_credentials';
    /** A network that FeexPay refuses for the shop is hidden this long, then offered again. */
    private const NETWORK_PAUSE = '-1 hour';
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PaymentProviderRegistry $providers,
        private readonly NairaRateService $nairaRate,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%env(string:COMMERCE_SETTINGS_ENCRYPTION_KEY)%')]
        private readonly string $encryptionKey,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%env(string:KKIAPAY_PUBLIC_KEY)%')]
        private readonly string $kkiapayPublicKey,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%env(string:KKIAPAY_PRIVATE_KEY)%')]
        private readonly string $kkiapayPrivateKey,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%env(string:KKIAPAY_SECRET_KEY)%')]
        private readonly string $kkiapaySecretKey,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%env(string:KKIAPAY_WEBHOOK_SECRET)%')]
        private readonly string $kkiapayWebhookSecret,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%env(bool:KKIAPAY_SANDBOX)%')]
        private readonly bool $kkiapaySandbox,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%env(string:FEEXPAY_ENV)%')]
        private readonly string $feexPayEnvironment,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%env(string:FEEXPAY_API_KEY)%')]
        private readonly string $feexPayApiKey,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%env(string:FEEXPAY_SHOP_ID)%')]
        private readonly string $feexPayShopId,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%env(string:FEEXPAY_WEBHOOK_SECRET)%')]
        private readonly string $feexPayWebhookSecret,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%env(bool:FEEXPAY_CARD_ENABLED)%')]
        private readonly bool $feexPayCardEnabled,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%env(string:FEEXPAY_DISABLED_COUNTRIES)%')]
        private readonly string $feexPayDisabledCountries,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%env(string:FEEXPAY_DISABLED_NETWORKS)%')]
        private readonly string $feexPayDisabledNetworks,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%env(string:CHECKOUT_PAYMENT_PROVIDERS)%')]
        private readonly string $checkoutProviders,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%kernel.environment%')]
        private readonly string $kernelEnvironment,
    ) {
    }

    /** Providers accepted for new orders. The others keep their webhooks and history but cannot take a payment. */
    public function isOfferedAtCheckout(string $provider): bool
    {
        return in_array($provider, array_map('trim', explode(',', $this->checkoutProviders)), true);
    }

    /**
     * Networks open for new payments. Every country is open unless FEEXPAY_DISABLED_COUNTRIES names it, and Nigeria also
     * needs a recent naira rate. FEEXPAY_DISABLED_NETWORKS closes single networks, and a network that FeexPay has just
     * refused for the shop is paused. Cards need an approved "Cards KYB" file at FeexPay.
     *
     * @return list<string>
     */
    public function feexPayChannels(): array
    {
        $closed = self::codes($this->feexPayDisabledCountries);
        $disabled = [...self::codes($this->feexPayDisabledNetworks), ...array_keys($this->refusedNetworks(self::NETWORK_PAUSE))];
        $channels = [];
        foreach (FeexPayCatalog::countries() as $country) {
            if (in_array(strtolower($country), $closed, true) || (FeexPayCatalog::country($country)['currency'] === NairaRateService::CURRENCY && $this->nairaRate->current() === null)) continue;
            array_push($channels, ...array_values(array_diff(array_keys(FeexPayCatalog::country($country)['networks']), $disabled)));
        }

        return $this->feexPayCardEnabled ? [...$channels, FeexPayProviderDefinition::CARD] : $channels;
    }

    /**
     * Networks that FeexPay refused for the shop itself, never for a customer, and that it has not accepted since.
     * Read from the attempts: only a request refused before any transaction existed has this code and no reference.
     *
     * @return array<string, \DateTimeImmutable> time of the last refusal by network
     */
    public function refusedNetworks(string $since): array
    {
        $rows = $this->entityManager->getRepository(Payment::class)->createQueryBuilder('payment')
            ->select('payment.channel AS channel, payment.createdAt AS createdAt, payment.providerReference AS reference')
            ->andWhere('payment.provider = :provider')->andWhere('payment.createdAt >= :since')->andWhere('payment.channel IS NOT NULL')
            ->andWhere('payment.providerReference IS NOT NULL OR (payment.status = :failed AND payment.failureCode = :closed)')
            ->setParameter('provider', FeexPayProviderDefinition::CODE)->setParameter('since', new \DateTimeImmutable($since))
            ->setParameter('failed', 'failed')->setParameter('closed', FeexPayProviderDefinition::NETWORK_CLOSED)
            ->orderBy('payment.createdAt', 'ASC')->getQuery()->getArrayResult();
        $refused = [];
        foreach ($rows as $row) {
            unset($refused[$row['channel']]);
            if ($row['reference'] === null) $refused[$row['channel']] = $row['createdAt'];
        }

        return $refused;
    }

    /**
     * Countries a customer can pay this total from, with the amount in their currency. An open country that cannot be paid
     * from right now (no naira rate, every network refused by FeexPay) stays in the list as unavailable.
     *
     * @param array<string, mixed>|null $cart
     *
     * @return list<array<string, mixed>>
     */
    public function payCountries(?array $cart, string $locale): array
    {
        $totalXof = $cart['totalsByCurrency'][0]['totalMinor'] ?? 0;
        if ($totalXof < 1 || !in_array('feexpay', array_column($this->publicPaymentOptions(), 'code'), true)) return [];
        $closed = self::codes($this->feexPayDisabledCountries);
        if (!in_array('ng', $closed, true)) $this->nairaRate->refreshIfDue();
        $open = $this->feexPayChannels();
        $switchedOff = self::codes($this->feexPayDisabledNetworks);
        $rate = $this->nairaRate->current();
        $naira = $rate === null ? null : NairaRateService::cartTotal($cart, $rate['rate']);
        $countries = [];
        foreach (FeexPayCatalog::countries() as $code) {
            $country = FeexPayCatalog::country($code);
            $isNaira = $country['currency'] === NairaRateService::CURRENCY;
            $amount = $isNaira && $naira !== null ? $naira['amount'] : $totalXof;
            $networks = [];
            foreach (array_keys($country['networks']) as $channel) {
                if (!in_array($channel, $open, true) || !FeexPayCatalog::acceptsAmount($channel, $amount)) continue;
                $network = FeexPayCatalog::network($channel);
                $networks[] = ['code' => $channel, 'name' => FeexPayCatalog::name($channel, $locale), 'flow' => $network['flow'], 'ussd' => $network['ussd'] === null ? null : str_replace('{amount}', (string) $amount, $network['ussd'])];
            }
            $offered = array_diff(array_keys($country['networks']), $switchedOff);
            $unavailable = !in_array(strtolower($code), $closed, true) && $offered !== [] && array_intersect($offered, $open) === [];
            if ($networks === [] && !$unavailable) continue;
            $countries[] = [
                'code' => $code, 'name' => $country['name'][$locale === 'fr' ? 'fr' : 'en'], 'currency' => $country['currency'], 'amountMinor' => $unavailable && $isNaira ? null : $amount, 'unavailable' => $unavailable,
                'dialCode' => $country['dial'], 'phonePattern' => $country['phone'], 'phoneExample' => $country['example'],
                'rate' => $isNaira && ($naira['converted'] ?? false) ? ['ngnPerThousandXof' => NairaRateService::format($rate['rate']), 'date' => $rate['date']->format(DATE_ATOM)] : null,
                'networks' => $networks,
            ];
        }

        return $countries;
    }

    /** @param array<string,mixed>|null $cart @return array<string,mixed> */
    public function checkoutQuote(?array $cart, string $locale): array
    {
        $items=$cart['items']??[];$valid=$items!==[]&&array_filter($items,static fn(array $i):bool=>!$i['available'])===[];$blockers=[];
        if($cart===null)$blockers[]='cart_not_found';elseif($items===[])$blockers[]='cart_empty';if($items!==[]&&!$valid)$blockers[]='cart_item_unavailable';
        $blockers=array_merge($blockers,$this->checkoutBlockers());$methods=$this->publicPaymentOptions();if($methods!==[]&&count(array_filter($methods,static fn(array $m):bool=>in_array('XOF',$m['currencies'],true)))===0)$blockers[]='payment_currency_unsupported';
        $total=$cart['totalsByCurrency'][0]['totalMinor']??null;
        return ['available'=>$blockers===[],'itemsValid'=>$valid,'shipping'=>$this->shippingQuote(),'paymentMethods'=>array_map(static fn(array $m):array=>['code'=>$m['code'],'publicKey'=>$m['publicKey'],'sandbox'=>$m['sandbox'],'currencies'=>$m['currencies'],'channels'=>$m['channels']],$methods),'payCountries'=>$this->payCountries($cart,$locale),'payableTotals'=>$cart===null?null:[['currency'=>'XOF','amountMinor'=>$total]],'blockers'=>array_values(array_unique($blockers))];
    }

    /** @return list<string> */
    private static function codes(string $list): array
    {
        return array_values(array_filter(array_map(static fn (string $code): string => strtolower(trim($code)), explode(',', $list))));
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
            $environmentConfigured = $provider === 'feexpay' ? $this->feexPayMode() !== null && $this->feexPayApiKey !== '' && $this->feexPayShopId !== '' && $this->feexPayWebhookSecret !== ''
                : $provider === 'kkiapay'
                && $this->kkiapayPublicKey !== ''
                && $this->kkiapayPrivateKey !== ''
                && $this->kkiapaySecretKey !== ''
                && $this->kkiapayWebhookSecret !== '';
            // Supplying the complete server-side credential set is an explicit opt-in to this provider.
            // Environment credentials opt in only when no explicit admin preference exists.
            // An owner who disables a provider in the admin must not have it silently re-enabled.
            $providerSettings = ['enabled' => array_key_exists('enabled', $entry) ? (bool) $entry['enabled'] : $environmentConfigured, 'offeredAtCheckout' => $this->isOfferedAtCheckout($provider)];
            foreach ($this->providers->get($provider)?->configurationFields() ?? [] as $field) {
                if ($field['secret']) {
                    $configuredKey = $field['configuredKey'] ?? ($field['key'] . 'Configured');
                    $providerSettings[$configuredKey] = $this->environmentCredential($provider, $field['key']) !== '' || ($this->canDecrypt() && isset($encrypted[$field['key']]));
                } else {
                    $default = $provider === 'kkiapay' ? match ($field['key']) { 'publicKey' => $this->kkiapayPublicKey, 'sandbox' => $this->kkiapaySandbox, default => null } : null;
                    if ($provider === 'feexpay' && $this->environmentCredential($provider, $field['key']) !== '') {
                        $providerSettings[$field['key']] = $this->environmentCredential($provider, $field['key']);
                        continue;
                    }
                    $providerSettings[$field['key']] = $fields[$field['key']] ?? ($default ?? ($field['default'] ?? ($field['type'] === 'checkbox' ? false : '')));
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
            unset($method['marketIds']);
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
                || !in_array($method['pricing'] ?? null, ['flat_rate', 'free'], true)
                || (($method['pricing'] ?? null) === 'flat_rate' && ($method['currency'] ?? null) !== 'XOF')
                || (($method['pricing'] ?? null) === 'flat_rate' && (!is_int($method['amountMinor'] ?? null) || $method['amountMinor'] < 0))
                || (($method['pricing'] ?? null) === 'free' && !in_array($method['amountMinor'] ?? 0, [0, null], true))
                || !is_bool($method['active'] ?? null)) {
                throw new \InvalidArgumentException(sprintf('Shipping method at index %d is invalid.', $index));
            }
            if (isset($methodCodes[$method['code']])) {
                throw new \InvalidArgumentException(sprintf('Shipping method code "%s" is duplicated.', $method['code']));
            }
            $methodCodes[$method['code']] = true;
            unset($methods[$index]['marketIds']);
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
                } elseif (array_key_exists($fieldId, $incoming)) {
                    if ($field['type'] === 'checkbox') {
                        if (!is_bool($incoming[$fieldId])) throw new \InvalidArgumentException(sprintf('Provider field "%s" must be a boolean.', $fieldId));
                        $settings['providers'][$provider]['fields'][$fieldId] = $incoming[$fieldId];
                    } else {
                        if (!is_string($incoming[$fieldId]) || mb_strlen($incoming[$fieldId]) > 2000) throw new \InvalidArgumentException(sprintf('Provider field "%s" is invalid.', $fieldId));
                        $settings['providers'][$provider]['fields'][$fieldId] = trim($incoming[$fieldId]);
                    }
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
            if (!$this->isOfferedAtCheckout($provider)) continue;
            $entry = $settings['providers'][$provider];
            $adapter = $this->providers->gateway($provider);
            $credentials = $this->credentialsForProvider($provider);
            $requiredConfigured = $adapter !== null && array_filter($adapter->configurationFields(), static fn (array $field): bool => $field['required'] && ($credentials[$field['key']] ?? '') === '') === [];
            if ($adapter !== null && $requiredConfigured && $adapter->supportsVerifiedCheckout() && $entry['enabled']) {
                $options[] = [
                    'code' => $provider,
                    'publicKey' => $credentials['publicKey'] ?? '',
                    'sandbox' => ($credentials['sandbox'] ?? '0') === '1',
                    'currencies' => $adapter->supportedCurrencies(),
                    'channels' => $provider === 'feexpay' ? $this->feexPayChannels() : [],
                ];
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
        if ($adapter === null || ($provider === 'feexpay' && $this->feexPayMode() === null)) return [];
        $all = $this->read(self::CREDENTIALS_KEY);
        $stored = is_array($all[$provider] ?? null) ? $all[$provider] : [];
        $plain = [];
        foreach ($adapter->configurationFields() as $field) {
            $environmentValue = $this->environmentCredential($provider, $field['key']);
            if ($environmentValue !== '') {
                $plain[$field['key']] = $environmentValue;
                continue;
            }
            if ($field['secret'] && $this->canDecrypt() && isset($stored[$field['key']])) {
                $plain[$field['key']] = $this->decrypt((string) $stored[$field['key']]);
            }
        }
        $settings = $this->read(self::SETTINGS_KEY);
        $publicFields = $settings['providers'][$provider]['fields'] ?? [];
        foreach ($adapter->configurationFields() as $field) {
            if (array_key_exists($field['key'], $plain)) continue;
            if (!$field['secret'] && isset($publicFields[$field['key']])) $plain[$field['key']] = (string) $publicFields[$field['key']];
            elseif (!$field['secret'] && $provider === 'kkiapay' && $field['key'] === 'publicKey' && $this->kkiapayPublicKey !== '') $plain[$field['key']] = $this->kkiapayPublicKey;
            elseif (!$field['secret'] && $provider === 'kkiapay' && $field['key'] === 'sandbox') $plain[$field['key']] = $this->kkiapaySandbox ? '1' : '0';
        }
        if ($provider === 'feexpay') {
            // Test keys start with test_key_. A mismatch would send a real key to the sandbox, or the reverse.
            if (isset($plain['apiKey']) && str_starts_with($plain['apiKey'], 'test_key_') !== ($this->feexPayMode() === 'sandbox')) return [];
            $plain['sandbox'] = $this->feexPayMode() === 'sandbox' ? '1' : '0';
        }
        return $plain;
    }

    /** @return list<string> */
    public function checkoutBlockers(): array
    {
        $settings = $this->adminSettings();
        $blockers = [];
        if ($settings['checkoutEnabled'] !== true) $blockers[] = 'checkout_disabled_by_owner';
        $options = $this->publicPaymentOptions();
        if ($options === []) {
            $enabledProviders = array_filter($settings['providers'], static fn (array $provider): bool => ($provider['enabled'] ?? false) === true && $provider['offeredAtCheckout']);
            $missingWebhookSecret = false;
            foreach ($enabledProviders as $providerCode => $_providerSettings) {
                $gateway = $this->providers->gateway((string) $providerCode);
                if (!$gateway instanceof \App\Payment\PaymentGatewayInterface) continue;
                $credentials = $this->credentialsForProvider((string) $providerCode);
                $missing = array_values(array_map(
                    static fn (array $field): string => $field['key'],
                    array_filter($gateway->configurationFields(), static fn (array $field): bool => $field['required'] && !isset($credentials[$field['key']]))
                ));
                if (count($missing) === 1 && $missing[0] === 'webhookSecret') $missingWebhookSecret = true;
            }
            $blockers[] = $missingWebhookSecret ? 'payment_provider_webhook_secret_missing' : 'payment_provider_credentials_missing';
        }
        return $blockers;
    }

    /** @return array<string, mixed> */
    public function publicCheckoutSettings(): array
    {
        $settings = $this->adminSettings();
        $options = $this->publicPaymentOptions();
        $configurationBlockers = $this->checkoutBlockers();
        return [
            'checkoutEnabled' => $settings['checkoutEnabled'],
            'available' => $configurationBlockers === [],
            // Delivery is arranged with the customer after the order; legacy rates are never offered or charged at checkout.
            'shipping' => ['methods' => []],
            'paymentMethods' => array_map(static fn (array $item): array => ['code' => $item['code'], 'publicKey' => $item['publicKey'], 'sandbox' => $item['sandbox'], 'currencies' => $item['currencies'], 'channels' => $item['channels']], $options),
            'policies' => $settings['policies'],
            'blockers' => $configurationBlockers,
        ];
    }

    /** @return array{configured: bool, pricing: string, amountMinor: ?int, currency: ?string, methods: list<array<string, mixed>>} */
    public function shippingQuote(): array
    {
        return [
            'configured' => false,
            'pricing' => 'flat_rate',
            'amountMinor' => null,
            'currency' => null,
            'selectedCode' => null,
            'methods' => [],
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

    /**
     * Sandbox is refused in production: its test numbers would mark orders as paid without any money.
     * @return 'sandbox'|'live'|null
     */
    private function feexPayMode(): ?string
    {
        return match ($this->feexPayEnvironment) {
            'live' => 'live',
            'sandbox' => $this->kernelEnvironment === 'prod' ? null : 'sandbox',
            default => null,
        };
    }

    private function environmentCredential(string $provider, string $field): string
    {
        if ($provider === 'feexpay') {
            return match ($field) {
                'apiKey' => $this->feexPayApiKey,
                'shopId' => $this->feexPayShopId,
                'webhookSecret' => $this->feexPayWebhookSecret,
                default => '',
            };
        }
        if ($provider !== 'kkiapay') return '';
        return match ($field) {
            'publicKey' => $this->kkiapayPublicKey,
            'privateKey' => $this->kkiapayPrivateKey,
            'secretKey' => $this->kkiapaySecretKey,
            'webhookSecret' => $this->kkiapayWebhookSecret,
            'sandbox' => $this->kkiapaySandbox ? '1' : '0',
            default => '',
        };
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
