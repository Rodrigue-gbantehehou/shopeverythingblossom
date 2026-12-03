<?php

namespace App\Controller\Api;

use App\Service\ApiResponseFactory;
use App\Service\CommerceSettingsService;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Exposes the current checkout gate without creating an order or payment.
 * Checkout remains closed until its commercial and payment configuration is verified.
 */
final class CheckoutController
{
    #[Route('/api/v1/checkout/availability', name: 'api_v1_checkout_availability', methods: ['GET'])]
    #[OA\Get(
        path: '/api/v1/checkout/availability',
        operationId: 'getCheckoutAvailability',
        summary: 'Read whether checkout is currently available',
        tags: ['Checkout'],
        responses: [new OA\Response(response: 200, description: 'Checkout gate and unresolved configuration requirements')],
    )]
    public function availability(CommerceSettingsService $settings, ApiResponseFactory $responses): JsonResponse
    {
        $commerce = $settings->publicCheckoutSettings();
        $response = $responses->success([
            'available' => false,
            'shipping' => ['configured' => count($commerce['shipping']['methods']) > 0, 'pricing' => 'configured_methods', 'methods' => $commerce['shipping']['methods']],
            'payment' => ['configured' => count($commerce['paymentMethods']) > 0, 'methods' => $commerce['paymentMethods']],
            'blockers' => $commerce['blockers'],
        ]);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
