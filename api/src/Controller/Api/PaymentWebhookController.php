<?php

namespace App\Controller\Api;

use App\Exception\PaymentWebhookException;
use App\Exception\PaymentWebhookAuthenticationException;
use App\Payment\PaymentProviderRegistry;
use App\Service\ApiResponseFactory;
use App\Service\CommerceSettingsService;
use App\Service\PaymentWebhookProcessor;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Accepts callbacks only from an installed gateway adapter and never trusts browser redirects. */
final class PaymentWebhookController
{
    #[Route('/api/v1/payment-webhooks/{provider}', name: 'api_v1_payment_webhook', requirements: ['provider' => '[a-z][a-z0-9_-]{1,79}'], methods: ['POST'])]
    #[OA\Post(path: '/api/v1/payment-webhooks/{provider}', operationId: 'receivePaymentWebhook', summary: 'Authenticate, verify and idempotently apply a payment provider webhook', tags: ['Payments'], parameters: [new OA\Parameter(name: 'provider', in: 'path', required: true, schema: new OA\Schema(type: 'string'))], responses: [new OA\Response(response: 204, description: 'Verified event applied or duplicate acknowledged'), new OA\Response(response: 400, description: 'Invalid verified notification'), new OA\Response(response: 401, description: 'Webhook authentication failed'), new OA\Response(response: 404, description: 'Unknown payment provider'), new OA\Response(response: 503, description: 'Provider has no verified webhook adapter or credentials')])]
    public function receive(
        string $provider,
        Request $request,
        PaymentProviderRegistry $providers,
        CommerceSettingsService $settings,
        PaymentWebhookProcessor $processor,
        ApiResponseFactory $responses,
    ): Response {
        if ($providers->get($provider) === null) {
            return $responses->failure([['status' => '404', 'code' => 'payment_provider_not_found', 'message' => 'This payment provider is not registered.']], Response::HTTP_NOT_FOUND);
        }
        $gateway = $providers->gateway($provider);
        $credentials = $settings->credentialsForProvider($provider);
        if ($gateway === null || $credentials === []) {
            return $responses->failure([['status' => '503', 'code' => 'payment_webhook_unavailable', 'message' => 'This payment provider is not configured for verified webhook processing.']], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        try {
            $notification = $gateway->verifyWebhook($request, $credentials);
            $result = $processor->apply($provider, $notification);
        } catch (PaymentWebhookException $exception) {
            return $responses->failure([['status' => '400', 'code' => 'invalid_payment_webhook', 'message' => $exception->getMessage()]], Response::HTTP_BAD_REQUEST);
        } catch (PaymentWebhookAuthenticationException) {
            return $responses->failure([['status' => '401', 'code' => 'invalid_payment_webhook_signature', 'message' => 'Webhook authentication failed.']], Response::HTTP_UNAUTHORIZED);
        } catch (\Throwable) {
            return $responses->failure([['status' => '503', 'code' => 'payment_webhook_processing_failed', 'message' => 'The payment event could not be safely processed.']], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        if ($result['paymentStatus'] === 'not_final') {
            // The provider still reports the transaction as pending: ask for a retry instead of acknowledging it.
            $response = $responses->failure([['status' => '503', 'code' => 'payment_not_final', 'message' => 'The payment is not final yet; retry later.']], Response::HTTP_SERVICE_UNAVAILABLE);
            $response->headers->set('Retry-After', '60');

            return $response;
        }

        return new Response('', Response::HTTP_NO_CONTENT, ['Cache-Control' => 'no-store']);
    }
}
