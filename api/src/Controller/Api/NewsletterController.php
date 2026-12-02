<?php

namespace App\Controller\Api;

use App\Dto\NewsletterSubscriptionInput;
use App\Service\ApiResponseFactory;
use App\Service\NewsletterSubscriptionService;
use OpenApi\Attributes as OA;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/newsletter/subscriptions', name: 'api_v1_newsletter_subscriptions_')]
final class NewsletterController
{
    public function __construct(
        #[Autowire(service: 'limiter.newsletter_subscription')]
        private readonly RateLimiterFactory $limiter,
    ) {
    }

    #[Route('', name: 'create', methods: ['POST'])]
    #[OA\Post(
        path: '/api/v1/newsletter/subscriptions',
        operationId: 'subscribeToNewsletter',
        summary: 'Record newsletter consent',
        tags: ['Newsletter'],
        parameters: [new OA\Parameter(name: 'lang', in: 'query', description: 'Subscriber language: en or fr', schema: new OA\Schema(type: 'string', enum: ['en', 'fr']))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/NewsletterSubscriptionInput')),
        responses: [
            new OA\Response(response: 202, description: 'Request accepted; confirmation and offer email are not sent until email delivery is configured'),
            new OA\Response(response: 422, description: 'Invalid email or missing consent'),
            new OA\Response(response: 429, description: 'Too many subscription requests'),
        ],
    )]
    public function create(
        Request $request,
        #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] NewsletterSubscriptionInput $input,
        NewsletterSubscriptionService $subscriptions,
        ApiResponseFactory $responses,
    ): JsonResponse {
        $limit = $this->limiter->create($request->getClientIp() ?? 'unknown')->consume(1);
        if (!$limit->isAccepted()) {
            $retryAfter = max(1, $limit->getRetryAfter()->getTimestamp() - time());
            $response = $responses->failure([[
                'status' => (string) Response::HTTP_TOO_MANY_REQUESTS,
                'code' => 'rate_limit_exceeded',
                'message' => 'Too many newsletter subscription requests. Please try again later.',
            ]], Response::HTTP_TOO_MANY_REQUESTS);
            $response->headers->set('Retry-After', (string) $retryAfter);
            $response->headers->set('Cache-Control', 'no-store');

            return $response;
        }

        $subscriptions->subscribe($input->email, (string) $request->attributes->get('_api_locale', 'en'));
        $response = $responses->success([
            'accepted' => true,
            'status' => 'pending_email_delivery',
        ], [], Response::HTTP_ACCEPTED);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
