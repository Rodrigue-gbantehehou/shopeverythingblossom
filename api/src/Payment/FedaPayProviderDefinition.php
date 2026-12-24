<?php

namespace App\Payment;

use App\Exception\PaymentWebhookAuthenticationException;
use App\Exception\PaymentWebhookException;
use App\Payment\Dto\PaymentInitiationRequest;
use App\Payment\Dto\PaymentInitiationResult;
use App\Payment\Dto\VerifiedPaymentNotification;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\HttpClient\HttpClientInterface;

#[AutoconfigureTag('app.payment_provider')]
final class FedaPayProviderDefinition extends ProviderDefinition implements PaymentGatewayInterface
{
    public function __construct(private readonly HttpClientInterface $httpClient)
    {
    }

    public function code(): string { return 'fedapay'; }
    public function label(): string { return 'FedaPay'; }
    public function supportedCurrencies(): array { return ['XOF']; }
    public function supportsVerifiedCheckout(): bool { return true; }

    public function configurationFields(): array
    {
        return [
            ['key' => 'secretKey', 'type' => 'password', 'label' => ['en' => 'Live API secret key', 'fr' => 'Clé secrète API Live'], 'secret' => true, 'required' => true, 'configuredKey' => 'secretConfigured'],
            ['key' => 'webhookSecret', 'type' => 'password', 'label' => ['en' => 'Live webhook signing secret', 'fr' => 'Secret de signature webhook Live'], 'secret' => true, 'required' => true, 'configuredKey' => 'webhookSecretConfigured'],
        ];
    }

    public function initiate(PaymentInitiationRequest $request, array $credentials): PaymentInitiationResult
    {
        $secretKey = $credentials['secretKey'] ?? '';
        if ($request->currency !== 'XOF' || $request->amountMinor < 1 || $secretKey === '') {
            throw new \InvalidArgumentException('FedaPay requires a positive XOF amount and a configured API secret key.');
        }

        $created = $this->apiRequest('POST', 'https://api.fedapay.com/v1/transactions', $secretKey, [
            'json' => [
                'description' => 'Shop Everything Blossom order '.$request->orderNumber,
                'amount' => $request->amountMinor,
                'currency' => ['iso' => 'XOF'],
                'callback_url' => $request->returnUrl,
                'customer' => ['email' => $request->customerEmail],
                'custom_metadata' => [
                    'order_id' => $request->orderId,
                    'order_number' => $request->orderNumber,
                    'payment_idempotency_key' => $request->idempotencyKey,
                ],
            ],
        ]);
        $transaction = $this->transactionData($created);
        $id = $transaction['id'] ?? null;
        if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
            throw new \RuntimeException('FedaPay did not return a transaction identifier.');
        }

        return $this->paymentLink((string) $id, $secretKey);
    }

    /** Recreate the one-time redirect URL after an idempotent checkout retry. @param array<string, string> $credentials */
    public function resume(string $transactionId, array $credentials): PaymentInitiationResult
    {
        if (!ctype_digit($transactionId) || ($credentials['secretKey'] ?? '') === '') {
            throw new \InvalidArgumentException('A valid FedaPay transaction and API secret key are required.');
        }
        return $this->paymentLink($transactionId, $credentials['secretKey']);
    }

    private function paymentLink(string $transactionId, string $secretKey): PaymentInitiationResult
    {
        $token = $this->apiRequest('POST', 'https://api.fedapay.com/v1/transactions/'.rawurlencode($transactionId).'/token', $secretKey);
        $url = $token['url'] ?? null;
        if (!is_string($url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new \RuntimeException('FedaPay did not return a valid checkout URL.');
        }
        $parsed = parse_url($url);
        if (($parsed['scheme'] ?? null) !== 'https' || !in_array(strtolower((string) ($parsed['host'] ?? '')), ['process.fedapay.com', 'sandbox-process.fedapay.com'], true)) {
            throw new \RuntimeException('FedaPay returned an unexpected checkout URL.');
        }

        return new PaymentInitiationResult('redirect', redirectUrl: $url, providerReference: $transactionId);
    }

    public function verifyWebhook(Request $request, array $credentials): VerifiedPaymentNotification
    {
        $payload = $request->getContent();
        $signatureHeader = $request->headers->get('x-fedapay-signature', '');
        $webhookSecret = $credentials['webhookSecret'] ?? '';
        if ($webhookSecret === '' || !is_string($signatureHeader) || !$this->signatureIsValid($payload, $signatureHeader, $webhookSecret)) {
            throw new PaymentWebhookAuthenticationException('Invalid FedaPay webhook signature.');
        }

        try {
            $event = json_decode($payload, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new PaymentWebhookException('The FedaPay webhook payload is not valid JSON.');
        }
        if (!is_array($event) || !is_string($event['name'] ?? null)) {
            throw new PaymentWebhookException('The FedaPay webhook event is invalid.');
        }
        $object = $event['object'] ?? $event['data']['object'] ?? $event['data'] ?? null;
        if (is_string($object)) {
            try { $object = json_decode($object, true, 16, JSON_THROW_ON_ERROR); } catch (\JsonException) { $object = null; }
        }
        $id = is_array($object) ? ($object['id'] ?? null) : null;
        if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
            throw new PaymentWebhookException('The FedaPay webhook does not contain a transaction identifier.');
        }

        $secretKey = $credentials['secretKey'] ?? '';
        if ($secretKey === '') throw new \RuntimeException('FedaPay API credentials are unavailable.');
        $transaction = $this->transactionData($this->apiRequest('GET', 'https://api.fedapay.com/v1/transactions/'.rawurlencode((string) $id), $secretKey));
        $remoteId = $transaction['id'] ?? null;
        $remoteAmount = $transaction['amount'] ?? null;
        // FedaPay's transaction response exposes currency_id rather than the ISO
        // currency object. This provider only creates XOF transactions; when an
        // ISO is present in a response, still reject an explicit mismatch.
        $currency = $transaction['currency']['iso'] ?? $transaction['currency']['iso_code'] ?? null;
        $metadata = $transaction['custom_metadata'] ?? [];
        $orderId = is_array($metadata) ? ($metadata['order_id'] ?? null) : null;
        $status = strtolower((string) ($transaction['status'] ?? ''));
        if ((string) $remoteId !== (string) $id || !is_numeric($remoteAmount) || (float) $remoteAmount !== (float) (int) $remoteAmount
            || ($currency !== null && strtoupper((string) $currency) !== 'XOF') || !is_string($orderId)
            || !preg_match('/^[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}$/', $orderId)
            || !in_array($status, ['approved', 'declined', 'canceled', 'pending'], true)) {
            throw new PaymentWebhookException('The FedaPay transaction does not match a valid XOF order.');
        }

        return new VerifiedPaymentNotification(
            eventId: (string) ($event['id'] ?? ((string) $id.':'.$event['name'])),
            transactionReference: (string) $id,
            orderId: strtolower($orderId),
            amountMinor: (int) $remoteAmount,
            currency: 'XOF',
            status: match ($status) { 'approved' => 'succeeded', 'declined', 'canceled' => 'failed', default => 'pending' },
        );
    }

    /** @return array<string, mixed> */
    private function apiRequest(string $method, string $url, string $secretKey, array $options = []): array
    {
        $response = $this->httpClient->request($method, $url, $options + [
            'headers' => ['Accept' => 'application/json', 'Authorization' => 'Bearer '.$secretKey],
            'timeout' => 12,
        ]);
        $body = $response->toArray(false);
        if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300 || !is_array($body)) {
            throw new \RuntimeException('FedaPay could not complete the payment request.');
        }
        return $body;
    }

    /** @param array<string, mixed> $response @return array<string, mixed> */
    private function transactionData(array $response): array
    {
        foreach (['v1/transaction', 'transaction', 'data'] as $key) {
            if (is_array($response[$key] ?? null)) return $response[$key];
        }
        return $response;
    }

    private function signatureIsValid(string $payload, string $header, string $secret): bool
    {
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            $pair = explode('=', trim($part), 2);
            if (count($pair) !== 2) continue;
            if ($pair[0] === 't' && ctype_digit($pair[1])) $timestamp = (int) $pair[1];
            if ($pair[0] === 's') $signatures[] = $pair[1];
        }
        if ($timestamp === null || abs(time() - $timestamp) > 300 || $signatures === []) return false;
        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
        foreach ($signatures as $signature) if (hash_equals($expected, $signature)) return true;
        return false;
    }
}
