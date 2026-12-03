<?php

namespace App\Controller\Api;

use App\Dto\ContactMessageInput;
use App\Entity\ContactMessage;
use App\Service\ApiResponseFactory;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/contact/messages', name: 'api_v1_contact_messages_')]
final class ContactController
{
    public function __construct(#[Autowire(service: 'limiter.contact_message_ip')] private readonly RateLimiterFactory $limiter) {}

    #[Route('', name: 'create', methods: ['POST'])]
    #[OA\Post(path: '/api/v1/contact/messages', operationId: 'submitContactMessage', summary: 'Submit a customer contact message', tags: ['Contact'], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/ContactMessageInput')), responses: [new OA\Response(response: 202, description: 'Message accepted'), new OA\Response(response: 422, description: 'Invalid message'), new OA\Response(response: 429, description: 'Too many messages')])]
    public function create(
        Request $request,
        #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] ContactMessageInput $input,
        EntityManagerInterface $entityManager,
        ApiResponseFactory $responses,
    ): JsonResponse {
        $limit = $this->limiter->create($request->getClientIp() ?? 'unknown')->consume(1);
        if (!$limit->isAccepted()) {
            $retryAfter = max(1, $limit->getRetryAfter()->getTimestamp() - time());
            $response = $responses->failure([['status' => '429', 'code' => 'rate_limit_exceeded', 'message' => 'Too many contact requests. Please try again later.']], Response::HTTP_TOO_MANY_REQUESTS);
            $response->headers->set('Retry-After', (string) $retryAfter);
            $response->headers->set('Cache-Control', 'no-store');
            return $response;
        }

        // Silently accept honeypot submissions without storing them.
        if (trim((string) $input->website) === '') {
            $locale = (string) $request->attributes->get('_api_locale', 'en');
            $entityManager->persist(new ContactMessage(trim($input->name), $input->email, trim($input->subject), trim($input->message), $locale));
            $entityManager->flush();
        }

        $response = $responses->success(['accepted' => true], [], Response::HTTP_ACCEPTED);
        $response->headers->set('Cache-Control', 'no-store');
        return $response;
    }
}
