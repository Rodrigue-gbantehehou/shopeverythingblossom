<?php

namespace App\Payment;

use App\Payment\Dto\PaymentInitiationRequest;
use App\Payment\Dto\PaymentInitiationResult;
use App\Payment\Dto\VerifiedPaymentNotification;
use App\Exception\PaymentWebhookAuthenticationException;
use Symfony\Component\HttpFoundation\Request;

/**
 * Real PSP adapters must implement this contract before being marked checkout-capable.
 * initiate() prepares the flow server-side and may return a redirect or safe public widget data.
 * A browser return/redirect is never a confirmation source. Implementations must authenticate
 * the webhook, query the PSP server-to-server, and return an event only after matching the
 * transaction reference, order reference, amount, and currency. Event replay protection is
 * enforced by the application use case and persisted transactionally before an order is paid.
 */
interface PaymentGatewayInterface extends PaymentProviderAdapterInterface
{
    /** @return list<string> ISO 4217 currencies accepted by the provider adapter. */
    public function supportedCurrencies(): array;

    /** @param array<string, string> $credentials */
    public function initiate(PaymentInitiationRequest $request, array $credentials): PaymentInitiationResult;

    /**
     * Authenticate the signature and verify the referenced transaction server-to-server.
     * Throw PaymentWebhookAuthenticationException for an invalid signature; never trust the payload alone.
     * @param array<string, string> $credentials
     */
    public function verifyWebhook(Request $request, array $credentials): VerifiedPaymentNotification;
}
