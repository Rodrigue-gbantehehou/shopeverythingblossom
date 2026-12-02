<?php

namespace App\Controller\Api;

use App\Dto\NewsletterUnsubscribeInput;
use App\Service\ApiResponseFactory;
use App\Service\NewsletterUnsubscribeService;
use OpenApi\Attributes as OA;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

final class NewsletterUnsubscribeController
{
    public function __construct(
        #[Autowire(service: 'limiter.newsletter_unsubscribe_ip')]
        private readonly RateLimiterFactory $limiter,
    ) {
    }

    #[Route('/api/v1/newsletter/unsubscribe', name: 'api_v1_newsletter_unsubscribe', methods: ['POST'])]
    #[OA\Post(
        path: '/api/v1/newsletter/unsubscribe',
        operationId: 'unsubscribeFromNewsletter',
        summary: 'Unsubscribe using a signed token from a newsletter email',
        tags: ['Newsletter'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/NewsletterUnsubscribeInput')),
        responses: [new OA\Response(response: 202, description: 'Request accepted whether or not the token identifies a current subscriber'), new OA\Response(response: 422, description: 'Malformed request'), new OA\Response(response: 429, description: 'Too many unsubscribe requests')],
    )]
    public function unsubscribe(
        Request $request,
        #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] NewsletterUnsubscribeInput $input,
        NewsletterUnsubscribeService $unsubscriptions,
        ApiResponseFactory $responses,
    ): JsonResponse {
        $limit = $this->limiter->create($request->getClientIp() ?? 'unknown')->consume(1);
        if (!$limit->isAccepted()) {
            $retryAfter = max(1, $limit->getRetryAfter()->getTimestamp() - time());
            $response = $responses->failure([[
                'status' => (string) Response::HTTP_TOO_MANY_REQUESTS,
                'code' => 'rate_limit_exceeded',
                'message' => 'Too many newsletter preference requests. Please try again later.',
            ]], Response::HTTP_TOO_MANY_REQUESTS);
            $response->headers->set('Retry-After', (string) $retryAfter);
            $response->headers->set('Cache-Control', 'no-store');

            return $response;
        }

        $unsubscriptions->unsubscribe($input->token);
        $response = $responses->success(['accepted' => true], [], Response::HTTP_ACCEPTED);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
