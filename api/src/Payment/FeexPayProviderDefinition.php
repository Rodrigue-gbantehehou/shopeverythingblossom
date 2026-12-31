<?php

namespace App\Payment;

use App\Exception\PaymentWebhookAuthenticationException;
use App\Exception\PaymentWebhookException;
use App\Payment\Dto\PaymentInitiationRequest;
use App\Payment\Dto\PaymentInitiationResult;
use App\Payment\Dto\VerifiedPaymentNotification;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\String\UnicodeString;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** FeexPay networks of FeexPayCatalog and hosted card page through the server-side REST API v2. The API key never reaches the browser. */
#[AutoconfigureTag('app.payment_provider')]
final class FeexPayProviderDefinition extends ProviderDefinition implements PaymentGatewayInterface
{
    public const CODE = 'feexpay';
    public const CARD = 'card';
    public const PAY_WITH_BANK = 'pay_with_bank_ng';
    public const MIN_AMOUNT = 100;
    public const MAX_AMOUNT = 2_000_000;
    private const SANDBOX_URL = 'https://sandbox-api.feexpay.me';
    private const LIVE_URL = 'https://api-v2.feexpay.me';
    /** A transfer sent just before the deadline can be confirmed a little later: the stock is kept that long. */
    private const TRANSFER_GRACE = '+10 minutes';
    private const SIGNATURE_TOLERANCE_SECONDS = 300;
    /** The bank route gives 305 for Opay, which is refused. The FeexPay and Korapay documentation both give 100004. */
    private const BANK_CODES = ['305' => '100004'];
    private const UUID_PATTERN = '/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/i';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function code(): string { return self::CODE; }
    public function label(): string { return 'FeexPay'; }
    public function supportedCurrencies(): array { return ['XOF']; }
    public function supportsVerifiedCheckout(): bool { return true; }

    public function configurationFields(): array
    {
        return [
            ['key' => 'apiKey', 'type' => 'password', 'label' => ['en' => 'Private API key', 'fr' => 'Clé API privée'], 'secret' => true, 'required' => true, 'configuredKey' => 'apiKeyConfigured'],
            ['key' => 'shopId', 'type' => 'text', 'label' => ['en' => 'Shop identifier', 'fr' => 'Identifiant de la boutique'], 'secret' => false, 'required' => true, 'default' => ''],
            ['key' => 'webhookSecret', 'type' => 'password', 'label' => ['en' => 'Webhook signing secret', 'fr' => 'Secret de signature du webhook'], 'secret' => true, 'required' => true, 'configuredKey' => 'webhookSecretConfigured'],
        ];
    }

    /** Returns 229 followed by the 10-digit Benin number, or null when the number is not valid. */
    public static function normalizePhone(string $phone): ?string
    {
        return FeexPayCatalog::normalizePhone('BJ', $phone);
    }

    /** Card payments accept foreign customers, so other countries must give the international prefix. */
    /** Failure code of a request refused because the network is not open for the shop. Such an attempt has no provider reference. */
    public const NETWORK_CLOSED = 'network_unavailable';

    public static function normalizeCardPhone(string $phone): ?string
    {
        $benin = self::normalizePhone($phone);
        if ($benin !== null) return $benin;

        return preg_match('/^(?:\+|00)([1-9]\d{7,14})$/', preg_replace('/[\s.()\-]/', '', trim($phone)) ?? '', $match) === 1 ? $match[1] : null;
    }

    /** FeexPay may add its fees to the requested amount. Anything beyond a plausible fee is refused. */
    public static function isAmountWithFees(int $requested, int $charged): bool
    {
        return $charged >= $requested && $charged <= $requested + intdiv($requested, 10) + 10_000;
    }

    /**
     * Customers are only ever redirected to a page hosted by FeexPay itself, or on an exact host documented for their network.
     *
     * @param list<string> $hosts
     */
    public static function isTrustedPaymentUrl(string $url, array $hosts = []): bool
    {
        $parts = parse_url($url);
        $host = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';

        return filter_var($url, FILTER_VALIDATE_URL) !== false && strlen($url) <= 500 && is_array($parts)
            && ($parts['scheme'] ?? '') === 'https' && !isset($parts['user']) && !isset($parts['port'])
            && ($host === 'feexpay.me' || str_ends_with($host, '.feexpay.me') || in_array($host, $hosts, true));
    }

    /** The body only depends on stored data, so a replay with the same key is byte-for-byte identical. */
    public function initiate(PaymentInitiationRequest $request, array $credentials): PaymentInitiationResult
    {
        if ($request->channel !== self::CARD) return $this->initiateNetwork($request, $credentials);
        if ($request->currency !== 'XOF' || $request->amountMinor < self::MIN_AMOUNT || $request->amountMinor > self::MAX_AMOUNT
            || preg_match('/^[1-9]\d{7,14}$/', (string) $request->payerPhone) !== 1 || preg_match(self::UUID_PATTERN, $request->idempotencyKey) !== 1) {
            throw new \InvalidArgumentException('FeexPay requires an XOF amount within limits, a valid phone and a UUID key.');
        }
        [$statusCode, $body] = $this->send($request, $credentials, 'init', $this->cardBody($request, $credentials));
        $reference = $this->acceptedReference($request, $statusCode, $body);
        $url = $body['payment_url'] ?? null;
        if (!is_string($url) || !self::isTrustedPaymentUrl($url)) throw $this->unusableAnswer($request, $url);

        return new PaymentInitiationResult('redirect', redirectUrl: $url, providerReference: $reference, expiresAt: $this->expiration($body['expires_at'] ?? null));
    }

    /** @param array<string, string> $credentials */
    private function initiateNetwork(PaymentInitiationRequest $request, array $credentials): PaymentInitiationResult
    {
        $network = FeexPayCatalog::network($request->channel);
        if ($network === null || $request->currency !== $network['currency'] || !FeexPayCatalog::acceptsAmount($network['code'], $request->amountMinor)
            || preg_match(self::UUID_PATTERN, $request->idempotencyKey) !== 1) {
            throw new \InvalidArgumentException('FeexPay requires a known network, its currency, an amount within its limits and a UUID key.');
        }
        if ($network['currency'] === 'NGN') return $this->initiateNigeria($request, $credentials);
        if (FeexPayCatalog::normalizePhone($network['country'], (string) $request->payerPhone) !== $request->payerPhone || ($network['flow'] === FeexPayCatalog::CODE && ($request->code ?? '') === '')) {
            throw new \InvalidArgumentException('FeexPay requires a phone number of the country, and a code for this network.');
        }

        [$firstName, $lastName] = $this->splitName((string) $request->payerName);
        $payload = [
            'shop' => $credentials['shopId'] ?? '',
            'amount' => $request->amountMinor,
            'phoneNumber' => (string) $request->payerPhone,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'callback_info' => $request->orderId,
        ];
        if (!$network['plain']) $payload['description'] = $this->description($request);
        foreach ($network['urls'] as $field) $payload[$field] = $request->returnUrl;
        if ($network['flow'] === FeexPayCatalog::CODE) $payload['otp'] = (string) $request->code;
        [$statusCode, $body] = $this->send($request, $credentials, $network['code'], $payload);
        $reference = $this->acceptedReference($request, $statusCode, $body);

        $url = $body['payment_url'] ?? null;
        if ($network['flow'] !== FeexPayCatalog::REDIRECT && ($url === null || $url === '')) return new PaymentInitiationResult('mobile_money', providerReference: $reference);
        if (!is_string($url) || !self::isTrustedPaymentUrl($url, $network['hosts'])) throw $this->unusableAnswer($request, $url);

        return new PaymentInitiationResult('redirect', redirectUrl: $url, providerReference: $reference);
    }

    /** @param array<string, mixed> $body */
    private function acceptedReference(PaymentInitiationRequest $request, int $statusCode, array $body): string
    {
        $reference = $body['reference'] ?? null;
        if ($statusCode < 200 || $statusCode >= 300 || !is_string($reference) || !$this->isReference($reference)) throw $this->refusal($request, $statusCode, $body);

        return $reference;
    }

    /** @param array<string, string> $credentials */
    private function initiateNigeria(PaymentInitiationRequest $request, array $credentials): PaymentInitiationResult
    {
        $channel = (string) $request->channel;
        $isTransfer = $channel !== self::PAY_WITH_BANK;
        if (!$isTransfer && ($request->bankCode ?? '') === '') throw new \InvalidArgumentException('FeexPay requires a bank.');
        [$firstName, $lastName] = $this->splitName((string) $request->payerName);
        [$statusCode, $body] = $this->send($request, $credentials, $channel, [
            'shop' => $credentials['shopId'] ?? '',
            'amount' => intdiv($request->amountMinor, 100),
            'description' => $this->description($request),
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $request->customerEmail,
            'callback_info' => $request->orderId,
        ] + ($isTransfer ? [] : ['bank_code' => (string) $request->bankCode] + (self::isPublicUrl($request->returnUrl) ? ['redirect_url' => $request->returnUrl] : [])));
        $reference = $this->acceptedReference($request, $statusCode, $body);
        if (!$isTransfer) {
            $url = $body['payment_url'] ?? null;
            if (is_string($url) && self::isTrustedPaymentUrl($url, FeexPayCatalog::network($channel)['hosts'] ?? [])) return new PaymentInitiationResult('redirect', redirectUrl: $url, providerReference: $reference);
            throw $this->unusableAnswer($request, $url);
        }

        $account = is_array($body['bank_account'] ?? null) ? $body['bank_account'] : [];
        $text = static fn (string $key): string => is_scalar($account[$key] ?? null) ? mb_substr(trim((string) $account[$key]), 0, 120) : '';
        $expected = $body['amount_expected'] ?? null;
        $charged = is_numeric($expected) && (float) $expected === (float) (int) $expected ? (int) $expected * 100 : 0;
        $deadline = $this->expiration($account['expires_at'] ?? null);
        // The customer has not seen the account yet, so a request that cannot be shown in full is closed without any loss.
        if (preg_match('/^\d{6,20}$/', $text('account_number')) !== 1 || $text('bank_name') === '' || $text('account_name') === ''
            || $deadline === null || !self::isAmountWithFees($request->amountMinor, $charged)) {
            throw $this->unusableAnswer($request, null);
        }

        return new PaymentInitiationResult('bank_transfer', clientPayload: [
            'bankName' => $text('bank_name'), 'accountNumber' => $text('account_number'), 'accountName' => $text('account_name'),
            'chargedMinor' => $charged, 'deadline' => $deadline->format(DATE_ATOM),
        ], providerReference: $reference, expiresAt: $deadline->modify(self::TRANSFER_GRACE));
    }

    /**
     * Banks offered by "Pay with Bank".
     *
     * @param array<string, string> $credentials
     *
     * @return list<array{code: string, name: string}>
     */
    public function nigeriaBanks(array $credentials): array
    {
        $response = $this->httpClient->request('GET', $this->baseUrl($credentials).'/api/transactions/public/requesttopay/'.self::PAY_WITH_BANK.'/banks', [
            'headers' => $this->headers($credentials), 'timeout' => 6, 'max_duration' => 8, 'max_redirects' => 0,
        ]);
        $body = json_decode($response->getContent(), true);
        $banks = [];
        foreach (is_array($body['banks'] ?? null) ? array_slice($body['banks'], 0, 300) : [] as $bank) {
            $code = is_array($bank) && is_scalar($bank['code'] ?? null) ? (string) $bank['code'] : '';
            $name = is_array($bank) && is_string($bank['name'] ?? null) ? mb_substr(trim($bank['name']), 0, 100) : '';
            if (preg_match('/^[A-Za-z0-9_-]{2,20}$/', $code) === 1 && $name !== '') $banks[] = ['code' => self::BANK_CODES[$code] ?? $code, 'name' => $name];
        }
        usort($banks, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        return $banks;
    }

    /**
     * One "Pay with Bank" request outside any order, for the diagnostic command. Null when FeexPay did not answer: the outcome is unknown.
     *
     * @param array<string, int|string> $payload
     * @param array<string, string> $credentials
     *
     * @return array{detail: string, reference: ?string, link: bool}|null
     */
    public function probePayWithBank(array $payload, array $credentials): ?array
    {
        try {
            $response = $this->httpClient->request('POST', $this->baseUrl($credentials).'/api/transactions/public/requesttopay/'.self::PAY_WITH_BANK, [
                'headers' => $this->headers($credentials) + ['Idempotency-Key' => \App\Util\UuidGenerator::generate()],
                'json' => ['shop' => $credentials['shopId']] + $payload, 'timeout' => 15, 'max_duration' => 20, 'max_redirects' => 0,
            ]);
            $statusCode = $response->getStatusCode();
            $body = json_decode($response->getContent(false), true);
        } catch (HttpClientException) {
            return null;
        }
        $body = is_array($body) ? $body : [];
        $reference = $body['reference'] ?? null;
        $url = $body['payment_url'] ?? null;
        $isAccepted = $statusCode >= 200 && $statusCode < 300;

        return [
            'detail' => self::refusalDetail($statusCode, $body),
            'reference' => is_string($reference) && $this->isReference($reference) ? $reference : null,
            'link' => $isAccepted && is_string($url) && self::isTrustedPaymentUrl($url, FeexPayCatalog::network(self::PAY_WITH_BANK)['hosts'] ?? []),
        ];
    }

    /** @param array<string, string> $credentials @param array<string, int|string> $payload @return array{int, array<string, mixed>} */
    private function send(PaymentInitiationRequest $request, array $credentials, string $route, array $payload): array
    {
        try {
            $response = $this->httpClient->request('POST', $this->baseUrl($credentials).'/api/transactions/public/requesttopay/'.$route, [
                'headers' => $this->headers($credentials) + ['Idempotency-Key' => $request->idempotencyKey],
                'json' => $payload,
                'timeout' => 15,
                'max_duration' => 20,
                'max_redirects' => 0,
            ]);
            $statusCode = $response->getStatusCode();
            $body = json_decode($response->getContent(false), true);
        } catch (HttpClientException $exception) {
            throw new FeexPayRequestException('FeexPay did not answer: '.$exception::class, definitive: false);
        }

        return [$statusCode, is_array($body) ? $body : []];
    }

    private function unusableAnswer(PaymentInitiationRequest $request, mixed $url): FeexPayRequestException
    {
        // Only the host is logged: the rest of the address gives access to the payment.
        $this->logger->error('FeexPay accepted the request but its answer cannot be shown.', ['order_id' => $request->orderId, 'channel' => $request->channel, 'host' => is_string($url) ? parse_url($url, PHP_URL_HOST) : null]);

        return new FeexPayRequestException('FeexPay returned an unusable answer.', definitive: true, failureCode: 'provider_unavailable');
    }

    /** @param array<string, mixed> $body */
    private function refusal(PaymentInitiationRequest $request, int $statusCode, array $body): FeexPayRequestException
    {
        $code = is_string($body['code'] ?? null) ? $body['code'] : '';
        $detail = self::refusalDetail($statusCode, $body);
        $this->logger->error('FeexPay refused a {channel} request for order {order_id}: {detail}', ['channel' => $request->channel, 'order_id' => $request->orderId, 'detail' => $detail]);
        // The documented answers that mean "this network is closed for the shop". A shop, key or server error is not one of them.
        $message = is_string($body['message'] ?? null) ? $body['message'] : '';
        $networkDown = str_contains($code, 'NETWORK_UNAVAILABLE') || ($statusCode === 403 && str_contains($code, 'ACCESS_DENIED'))
            || ($statusCode === 404 && preg_match('/channel not configured/i', $message) === 1);
        // 422 means that this key already belongs to a transaction, so its outcome is still unknown.
        $definitive = $networkDown || ($statusCode >= 400 && $statusCode < 500 && !in_array($statusCode, [408, 409, 422, 429], true));
        return new FeexPayRequestException(
            sprintf('FeexPay answered HTTP %d.', $statusCode),
            definitive: $definitive,
            serverError: $statusCode >= 500,
            failureCode: match (true) {
                $networkDown => self::NETWORK_CLOSED,
                str_contains($code, 'OTP') => 'code_invalid',
                str_contains($code, 'PHONE_NUMBER'), str_contains($code, 'TEST_NUMBER') => 'invalid_number',
                in_array($statusCode, [401, 403, 404], true), $statusCode >= 500 => 'provider_unavailable',
                default => 'not_started',
            },
            detail: $detail,
        );
    }

    /** @param array<string, mixed> $body */
    private static function refusalDetail(int $statusCode, array $body): string
    {
        $parts = [];
        array_walk_recursive($body, static function (mixed $value, int|string $key) use (&$parts): void {
            if (count($parts) < 6 && is_scalar($value) && in_array((string) $key, ['code', 'error', 'message', 'msg', 'field', 'path', 'property', 'reason', '0', '1', '2'], true)) $parts[] = (string) $value;
        });
        // FeexPay may repeat what was sent: addresses, links, keys and phone or account numbers are removed.
        $text = preg_replace(['~https?://\S+~i', '/\S+@\S+/', '/\b(?:fp|fxp|test_key|live_key)_\w+/i', '/\+?\d[\d .-]{5,}\d/'], ['[url]', '[email]', '[key]', '[number]'], implode(' - ', array_unique($parts))) ?? '';

        return mb_substr(trim('HTTP '.$statusCode.' '.trim(preg_replace('/\s+/', ' ', $text) ?? '')), 0, 180);
    }

    /** Banks refuse a return address that only exists on a developer's computer. */
    private static function isPublicUrl(string $url): bool
    {
        $host = (string) parse_url($url, PHP_URL_HOST);

        return parse_url($url, PHP_URL_SCHEME) === 'https' && str_contains($host, '.') && filter_var($host, FILTER_VALIDATE_IP) === false && preg_match('/\.(?:local|localhost|test|internal)$/', $host) !== 1;
    }

    public function verifyWebhook(Request $request, array $credentials): VerifiedPaymentNotification
    {
        $payload = $request->getContent();
        if (!$this->signatureIsValid($request, $payload, $credentials['webhookSecret'] ?? '')) {
            throw new PaymentWebhookAuthenticationException('Invalid FeexPay webhook signature.');
        }
        $event = (string) $request->headers->get('x-feexpay-event', '');
        if ($event !== '' && !str_starts_with($event, 'transaction.')) {
            throw new PaymentWebhookException('This FeexPay event is not a customer payment.');
        }
        $data = json_decode($payload, true);
        $reference = is_array($data) ? ($data['reference'] ?? null) : null;
        if (!is_string($reference) || !$this->isReference($reference)) {
            throw new PaymentWebhookException('The FeexPay webhook does not contain a transaction reference.');
        }
        $orderId = $data['callback_info'] ?? null;
        if (!is_string($orderId) || preg_match(self::UUID_PATTERN, $orderId) !== 1) {
            throw new PaymentWebhookException('The FeexPay webhook does not reference an order.');
        }

        return $this->verifyTransaction($reference, $orderId, $credentials);
    }

    /**
     * Reads the transaction from FeexPay and checks it against the expected order.
     * The processor then compares the amount and currency with the stored payment.
     *
     * @param array<string, string> $credentials
     */
    public function verifyTransaction(string $reference, string $orderId, array $credentials): VerifiedPaymentNotification
    {
        try {
            $response = $this->httpClient->request('GET', $this->baseUrl($credentials).'/api/transactions/public/single/status/'.rawurlencode($reference), [
                'headers' => $this->headers($credentials),
                'timeout' => 8,
                'max_duration' => 10,
                'max_redirects' => 0,
            ]);
            $statusCode = $response->getStatusCode();
            $transaction = json_decode($response->getContent(false), true);
        } catch (HttpClientException $exception) {
            throw new \RuntimeException('FeexPay status is unavailable: '.$exception::class);
        }
        if ($statusCode < 200 || $statusCode >= 300 || !is_array($transaction)) {
            throw new \RuntimeException(sprintf('FeexPay status answered HTTP %d.', $statusCode));
        }

        $status = match (strtoupper(trim((string) ($transaction['status'] ?? '')))) {
            'SUCCESSFUL' => 'succeeded',
            'FAILED' => 'failed',
            'PENDING', 'IN PENDING STATE' => 'pending',
            default => throw new PaymentWebhookException('FeexPay returned an unknown transaction status.'),
        };
        $amount = $transaction['amount'] ?? null;
        $currency = $transaction['currency'] ?? null;
        $remoteOrder = $transaction['callback_info'] ?? null;
        if (($transaction['reference'] ?? null) !== $reference
            || !is_numeric($amount) || (float) $amount !== (float) (int) $amount
            || (!in_array($currency, ['XOF', 'XAF', 'NGN'], true) && !($currency === null && $status !== 'succeeded'))
            // An absent callback_info is tolerated: the order then comes from our own record or from the signed webhook.
            || ($remoteOrder !== null && $remoteOrder !== '' && (!is_string($remoteOrder) || strcasecmp($remoteOrder, $orderId) !== 0))) {
            throw new PaymentWebhookException('The FeexPay transaction does not match a valid order.');
        }

        return new VerifiedPaymentNotification(
            // Deduplicating on reference + status also covers manual resends, which carry a new delivery id,
            // and the case where the status page confirmed the payment before the webhook arrived.
            eventId: $reference.':'.$status,
            transactionReference: $reference,
            orderId: strtolower($orderId),
            // Naira are stored in kobo, like every currency with two decimals. The F CFA has none.
            amountMinor: (int) $amount * FeexPayCatalog::minorUnits($currency),
            currency: $currency,
            status: $status,
            failureCode: $status === 'failed' ? $this->failureCode((string) ($transaction['reason'] ?? '')) : null,
        );
    }

    private function signatureIsValid(Request $request, string $payload, string $secret): bool
    {
        $timestamp = (string) $request->headers->get('x-feexpay-timestamp', '');
        $deliveryId = (string) $request->headers->get('x-feexpay-delivery-id', '');
        if ($secret === '' || $deliveryId === '' || preg_match('/^\d{1,12}$/', $timestamp) !== 1
            || abs(time() - (int) $timestamp) > self::SIGNATURE_TOLERANCE_SECONDS) {
            return false;
        }
        $expected = self::signature($timestamp, $deliveryId, $payload, $secret);
        $valid = false;
        foreach (explode(',', (string) $request->headers->get('x-feexpay-signature', '')) as $part) {
            [$version, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($version === 'v1' && hash_equals($expected, $value)) $valid = true;
        }

        return $valid;
    }

    public static function signature(string $timestamp, string $deliveryId, string $payload, string $secret): string
    {
        return hash_hmac('sha256', $timestamp.'.'.$deliveryId.'.'.$payload, $secret);
    }

    /** Maps the operator reason to a small public vocabulary; the raw reason is never shown to customers. */
    private function failureCode(string $reason): string
    {
        $reason = strtoupper((new UnicodeString($reason))->ascii()->toString());

        return match (true) {
            preg_match('/OTP/', $reason) === 1 => 'code_invalid',
            preg_match('/LOW_BALANCE|INSUFFI/', $reason) === 1 => 'insufficient_balance',
            preg_match('/PAYER_NOT_FOUND|PHONE_NUMBER|NOT[ _]REGISTERED/', $reason) === 1 => 'invalid_number',
            preg_match('/CARTE? EXPIR|EXPIRED[ _]CARD/', $reason) === 1 => 'card_expired',
            preg_match('/3-?D|AUTHENTI/', $reason) === 1 => 'authentication_failed',
            preg_match('/TIMEOUT|TIMED OUT|EXPIRED/', $reason) === 1 => 'timeout',
            preg_match('/REJECT|DECLIN|REFUS|CANCEL/', $reason) === 1 => 'declined',
            default => 'unknown',
        };
    }

    /** @param array<string, string> $credentials */
    private function baseUrl(array $credentials): string
    {
        return match ($credentials['sandbox'] ?? null) {
            '1' => self::SANDBOX_URL,
            '0' => self::LIVE_URL,
            default => throw new \RuntimeException('The FeexPay environment is not configured.'),
        };
    }

    /** @param array<string, string> $credentials @return array<string, string> */
    private function headers(array $credentials): array
    {
        if (($credentials['apiKey'] ?? '') === '' || ($credentials['shopId'] ?? '') === '') {
            throw new \RuntimeException('FeexPay credentials are incomplete.');
        }

        return ['Accept' => 'application/json', 'Authorization' => 'Bearer '.$credentials['apiKey']];
    }

    private function isReference(string $reference): bool
    {
        return preg_match('/^[A-Za-z0-9_-]{6,150}$/', $reference) === 1;
    }

    /** @param array<string, string> $credentials @return array<string, string> */
    private function cardBody(PaymentInitiationRequest $request, array $credentials): array
    {
        [$firstName, $lastName] = $this->splitName((string) $request->payerName);
        $country = strtoupper((string) $request->countryCode);

        // FeexPay requires these fields; most Beninese addresses have no postal code, so its documented value is used.
        return [
            'shop' => $credentials['shopId'] ?? '',
            'amount' => (string) $request->amountMinor,
            'phoneNumber' => (string) $request->payerPhone,
            'description' => $this->description($request),
            'callback_info' => $request->orderId,
            'currency' => 'XOF',
            'first_name' => $firstName !== '' ? $firstName : 'Client',
            'last_name' => $lastName !== '' ? $lastName : ($firstName !== '' ? $firstName : 'Client'),
            'email' => $request->customerEmail,
            'city' => mb_substr($this->plain((string) $request->city), 0, 50),
            'zip' => ($request->postalCode ?? '') !== '' ? (string) $request->postalCode : ($country === 'BJ' ? '00229' : '00000'),
            'country' => $country,
            'return_url' => $request->returnUrl,
            'cancel_url' => $request->returnUrl,
        ];
    }

    private function description(PaymentInitiationRequest $request): string
    {
        return mb_substr('Commande '.$this->plain($request->orderNumber), 0, 40);
    }

    private function expiration(mixed $value): ?\DateTimeImmutable
    {
        if (!is_string($value)) return null;
        try { $date = new \DateTimeImmutable($value); } catch (\Exception) { return null; }

        // An absurd date must neither close the attempt at once nor hold the stock for days.
        return $date > new \DateTimeImmutable('+1 minute') && $date <= new \DateTimeImmutable('+2 hours')
            ? $date->setTimezone(new \DateTimeZone(date_default_timezone_get())) : null;
    }

    /** @return array{string, string} */
    private function splitName(string $name): array
    {
        $parts = explode(' ', $this->plain($name), 2);

        return [mb_substr($parts[0], 0, 50), mb_substr($parts[1] ?? '', 0, 50)];
    }

    /** FeexPay asks for text without special characters. */
    private function plain(string $value): string
    {
        $ascii = (new UnicodeString($value))->ascii()->toString();

        return trim(preg_replace('/[^A-Za-z0-9]+/', ' ', $ascii) ?? '');
    }
}
