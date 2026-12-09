<?php

namespace App\Payment;

use App\Exception\PaymentWebhookAuthenticationException;
use App\Exception\PaymentWebhookException;
use App\Payment\Dto\PaymentInitiationRequest;
use App\Payment\Dto\PaymentInitiationResult;
use App\Payment\Dto\VerifiedPaymentNotification;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('app.payment_provider')]
final class KkiapayProviderDefinition extends ProviderDefinition implements PaymentGatewayInterface
{
    public function __construct(private readonly HttpClientInterface $httpClient)
    {
    }

    public function code(): string { return 'kkiapay'; }
    public function label(): string { return 'Kkiapay'; }

    public function configurationFields(): array
    {
        return [
            ['key' => 'publicKey', 'type' => 'text', 'label' => ['en' => 'Public key', 'fr' => 'Clé publique'], 'secret' => false, 'required' => true, 'default' => 'c7fd952ed44a6fa177f4ab144786cb76d389926a'],
            ['key' => 'privateKey', 'type' => 'password', 'label' => ['en' => 'Private key', 'fr' => 'Clé privée'], 'secret' => true, 'required' => true, 'configuredKey' => 'privateKeyConfigured'],
            ['key' => 'secretKey', 'type' => 'password', 'label' => ['en' => 'Secret key', 'fr' => 'Clé secrète'], 'secret' => true, 'required' => true, 'configuredKey' => 'secretConfigured'],
            ['key' => 'webhookSecret', 'type' => 'password', 'label' => ['en' => 'Webhook signing secret', 'fr' => 'Secret de signature du webhook'], 'secret' => true, 'required' => true, 'configuredKey' => 'webhookSecretConfigured'],
            ['key' => 'sandbox', 'type' => 'checkbox', 'label' => ['en' => 'Use sandbox', 'fr' => 'Utiliser le bac à sable'], 'secret' => false, 'required' => false, 'default' => false],
        ];
    }

    public function supportsVerifiedCheckout(): bool { return true; }
    public function supportedCurrencies(): array { return ['XOF']; }

    public function initiate(PaymentInitiationRequest $request, array $credentials): PaymentInitiationResult
    {
        if (strtoupper($request->currency) !== 'XOF') {
            throw new \InvalidArgumentException('Kkiapay checkout supports XOF only.');
        }
        if ($request->amountMinor < 1 || !isset($credentials['publicKey']) || $credentials['publicKey'] === '') {
            throw new \InvalidArgumentException('Kkiapay requires a positive XOF amount and a configured public key.');
        }

        return new PaymentInitiationResult('client_widget', clientPayload: [
            'amount' => $request->amountMinor,
            'key' => $credentials['publicKey'],
            'partnerId' => $request->orderId,
            'data' => $request->orderNumber,
            'email' => $request->customerEmail,
            'callback' => $request->returnUrl,
            'position' => 'center',
            'sandbox' => ($credentials['sandbox'] ?? '0') === '1',
        ]);
    }

    public function verifyWebhook(Request $request, array $credentials): VerifiedPaymentNotification
    {
        $providedSecret = $request->headers->get('x-kkiapay-secret');
        $expectedSecret = $credentials['webhookSecret'] ?? '';
        if (!is_string($providedSecret) || $providedSecret === '' || $expectedSecret === '' || !hash_equals($expectedSecret, $providedSecret)) {
            throw new PaymentWebhookAuthenticationException('Invalid Kkiapay webhook secret.');
        }

        try {
            $payload = json_decode($request->getContent(), true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new PaymentWebhookException('The Kkiapay webhook payload is not valid JSON.');
        }
        if (!is_array($payload)
            || !is_string($payload['transactionId'] ?? null)
            || trim($payload['transactionId']) === ''
            || !is_string($payload['partnerId'] ?? null)
            || !preg_match('/^[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}$/', $payload['partnerId'])
            || !in_array($payload['event'] ?? null, ['transaction.success', 'transaction.failed'], true)) {
            throw new PaymentWebhookException('The Kkiapay webhook is missing a valid transaction, order reference, or event.');
        }

        $transaction = $this->verifyTransaction(trim($payload['transactionId']), $credentials);
        $remoteReference = $transaction['transactionId'] ?? $transaction['transaction_id'] ?? null;
        $remotePartnerId = $transaction['partnerId'] ?? $transaction['partner_id'] ?? null;
        $remoteAmount = $transaction['amount'] ?? null;
        $remoteStatus = strtoupper((string) ($transaction['status'] ?? ''));
        if (!is_string($remoteReference) || !hash_equals(trim($payload['transactionId']), $remoteReference)
            || !is_string($remotePartnerId) || !hash_equals(strtolower($payload['partnerId']), strtolower($remotePartnerId))
            || !is_numeric($remoteAmount) || (float) $remoteAmount !== (float) (int) $remoteAmount
            || !in_array($remoteStatus, ['SUCCESS', 'FAILED', 'PENDING'], true)) {
            throw new PaymentWebhookException('The transaction returned by Kkiapay does not match this notification.');
        }

        return new VerifiedPaymentNotification(
            eventId: trim($payload['transactionId']).':'.$payload['event'],
            transactionReference: $remoteReference,
            orderId: strtolower($remotePartnerId),
            amountMinor: (int) $remoteAmount,
            currency: 'XOF',
            status: match ($remoteStatus) {
                'SUCCESS' => 'succeeded',
                'FAILED' => 'failed',
                default => 'pending',
            },
        );
    }

    /** @param array<string, string> $credentials @return array<string, mixed> */
    private function verifyTransaction(string $transactionId, array $credentials): array
    {
        foreach (['publicKey', 'privateKey', 'secretKey'] as $key) {
            if (!isset($credentials[$key]) || $credentials[$key] === '') {
                throw new \RuntimeException('Kkiapay server verification credentials are incomplete.');
            }
        }

        $baseUrl = ($credentials['sandbox'] ?? '0') === '1' ? 'https://api-sandbox.kkiapay.me' : 'https://api.kkiapay.me';
        $response = $this->httpClient->request('POST', $baseUrl.'/api/v1/transactions/status', [
            'json' => ['transactionId' => $transactionId],
            'headers' => [
                'Accept' => 'application/json',
                'X-API-KEY' => $credentials['publicKey'],
                'X-PRIVATE-KEY' => $credentials['privateKey'],
                'X-SECRET-KEY' => $credentials['secretKey'],
            ],
            'timeout' => 8,
        ]);
        $body = $response->toArray(false);
        if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300 || !is_array($body)) {
            throw new \RuntimeException('Kkiapay transaction verification could not be completed.');
        }
        if (is_array($body['data'] ?? null)) {
            $body = $body['data'];
        }

        return $body;
    }
}
