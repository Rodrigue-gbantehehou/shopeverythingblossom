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

/** FeexPay mobile money (Benin) and hosted card page through the server-side REST API v2. The API key never reaches the browser. */
#[AutoconfigureTag('app.payment_provider')]
final class FeexPayProviderDefinition extends ProviderDefinition implements PaymentGatewayInterface
{
    public const CODE = 'feexpay';
    public const NETWORKS = ['mtn', 'moov', 'celtiis_bj'];
    public const CARD = 'card';
    public const CHANNELS = [...self::NETWORKS, self::CARD];
    public const MIN_AMOUNT = 100;
    public const MAX_AMOUNT = 2_000_000;
    private const SANDBOX_URL = 'https://sandbox-api.feexpay.me';
    private const LIVE_URL = 'https://api-v2.feexpay.me';
    private const SIGNATURE_TOLERANCE_SECONDS = 300;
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
        $digits = preg_replace('/[\s.()\-]/', '', trim($phone)) ?? '';
        $national = preg_replace('/^(?:\+|00)?229(?=01\d{8}$)/', '', $digits) ?? '';

        return preg_match('/^01\d{8}$/', $national) === 1 ? '229'.$national : null;
    }

    /** Card payments accept foreign customers, so other countries must give the international prefix. */
    public static function normalizeCardPhone(string $phone): ?string
    {
        $benin = self::normalizePhone($phone);
        if ($benin !== null) return $benin;

        return preg_match('/^(?:\+|00)([1-9]\d{7,14})$/', preg_replace('/[\s.()\-]/', '', trim($phone)) ?? '', $match) === 1 ? $match[1] : null;
    }

    /** Customers are only ever redirected to a page hosted by FeexPay itself. */
    public static function isTrustedPaymentUrl(string $url): bool
    {
        $parts = parse_url($url);
        $host = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';

        return filter_var($url, FILTER_VALIDATE_URL) !== false && strlen($url) <= 500 && is_array($parts)
            && ($parts['scheme'] ?? '') === 'https' && !isset($parts['user']) && !isset($parts['port'])
            && ($host === 'feexpay.me' || str_ends_with($host, '.feexpay.me'));
    }

    /** The body only depends on stored data, so a replay with the same key is byte-for-byte identical. */
    public function initiate(PaymentInitiationRequest $request, array $credentials): PaymentInitiationResult
    {
        if ($request->currency !== 'XOF' || $request->amountMinor < self::MIN_AMOUNT || $request->amountMinor > self::MAX_AMOUNT
            || !in_array($request->channel, self::CHANNELS, true)
            || preg_match($request->channel === self::CARD ? '/^[1-9]\d{7,14}$/' : '/^22901\d{8}$/', (string) $request->payerPhone) !== 1
            || preg_match(self::UUID_PATTERN, $request->idempotencyKey) !== 1) {
            throw new \InvalidArgumentException('FeexPay requires an XOF amount within limits, a valid phone, a channel and a UUID key.');
        }
        $isCard = $request->channel === self::CARD;
        $payload = $this->requestBody($request, $credentials, $isCard);

        try {
            $response = $this->httpClient->request('POST', $this->baseUrl($credentials).'/api/transactions/public/requesttopay/'.($isCard ? 'init' : $request->channel), [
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

        $body = is_array($body) ? $body : [];
        $reference = $body['reference'] ?? null;
        if ($statusCode >= 200 && $statusCode < 300 && is_string($reference) && $this->isReference($reference)) {
            if (!$isCard) return new PaymentInitiationResult('mobile_money', providerReference: $reference);
            $url = $body['payment_url'] ?? null;
            if (is_string($url) && self::isTrustedPaymentUrl($url)) {
                return new PaymentInitiationResult('redirect', redirectUrl: $url, providerReference: $reference, expiresAt: $this->expiration($body['expires_at'] ?? null));
            }
            $this->logger->error('FeexPay returned an unexpected card payment URL.', ['order_id' => $request->orderId]);
            throw new FeexPayRequestException('FeexPay returned an unexpected card payment URL.', definitive: true, failureCode: 'provider_unavailable');
        }

        $code = is_string($body['code'] ?? null) ? $body['code'] : '';
        $this->logger->warning('FeexPay refused a payment request.', ['http_status' => $statusCode, 'code' => $code, 'order_id' => $request->orderId]);
        $networkDown = str_contains($code, 'NETWORK_UNAVAILABLE');
        // 422 means that this key already belongs to a transaction, so its outcome is still unknown.
        $definitive = $networkDown || ($statusCode >= 400 && $statusCode < 500 && !in_array($statusCode, [408, 409, 422, 429], true));
        throw new FeexPayRequestException(
            sprintf('FeexPay answered HTTP %d.', $statusCode),
            definitive: $definitive,
            serverError: $statusCode >= 500,
            failureCode: match (true) {
                $networkDown => 'network_unavailable',
                str_contains($code, 'PHONE_NUMBER'), str_contains($code, 'TEST_NUMBER') => 'invalid_number',
                in_array($statusCode, [401, 403, 404], true), $statusCode >= 500 => 'provider_unavailable',
                default => 'unknown',
            },
        );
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
            || ($currency !== 'XOF' && !($currency === null && $status !== 'succeeded'))
            // An absent callback_info is tolerated: the order then comes from our own record or from the signed webhook.
            || ($remoteOrder !== null && $remoteOrder !== '' && (!is_string($remoteOrder) || strcasecmp($remoteOrder, $orderId) !== 0))) {
            throw new PaymentWebhookException('The FeexPay transaction does not match a valid XOF order.');
        }

        return new VerifiedPaymentNotification(
            // Deduplicating on reference + status also covers manual resends, which carry a new delivery id,
            // and the case where the status page confirmed the payment before the webhook arrived.
            eventId: $reference.':'.$status,
            transactionReference: $reference,
            orderId: strtolower($orderId),
            amountMinor: (int) $amount,
            currency: 'XOF',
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

    /** @param array<string, string> $credentials @return array<string, int|string> */
    private function requestBody(PaymentInitiationRequest $request, array $credentials, bool $isCard): array
    {
        [$firstName, $lastName] = $this->splitName((string) $request->payerName);
        $body = [
            'shop' => $credentials['shopId'] ?? '',
            'amount' => $isCard ? (string) $request->amountMinor : $request->amountMinor,
            'phoneNumber' => (string) $request->payerPhone,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'description' => mb_substr('Commande '.$this->plain($request->orderNumber), 0, 40),
            'callback_info' => $request->orderId,
        ];
        if (!$isCard) return $body;

        $country = strtoupper((string) $request->countryCode);
        // FeexPay requires these fields; most Beninese addresses have no postal code, so its documented value is used.
        return [
            'currency' => 'XOF',
            'first_name' => $firstName !== '' ? $firstName : 'Client',
            'last_name' => $lastName !== '' ? $lastName : ($firstName !== '' ? $firstName : 'Client'),
            'email' => $request->customerEmail,
            'city' => mb_substr($this->plain((string) $request->city), 0, 50),
            'zip' => ($request->postalCode ?? '') !== '' ? (string) $request->postalCode : ($country === 'BJ' ? '00229' : '00000'),
            'country' => $country,
            'return_url' => $request->returnUrl,
            'cancel_url' => $request->returnUrl,
        ] + $body;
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
