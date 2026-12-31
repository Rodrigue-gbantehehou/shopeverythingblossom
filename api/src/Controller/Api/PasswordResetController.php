<?php

namespace App\Controller\Api;

use App\Dto\PasswordResetConfirmInput;
use App\Dto\PasswordResetRequestInput;
use App\Service\ApiResponseFactory;
use App\Service\PasswordResetQueue;
use App\Service\PasswordResetService;
use App\Service\TransactionalEmailSender;
use OpenApi\Attributes as OA;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/auth', name: 'api_v1_auth_password_')]
final class PasswordResetController
{
    public function __construct(
        #[Autowire(service: 'limiter.password_reset_request_ip')]
        private readonly RateLimiterFactory $requestIpLimiter,
        #[Autowire(service: 'limiter.password_reset_request_email')]
        private readonly RateLimiterFactory $requestEmailLimiter,
        #[Autowire(service: 'limiter.password_reset_confirm_ip')]
        private readonly RateLimiterFactory $confirmIpLimiter,
    ) {
    }

    #[Route('/forgot-password', name: 'request', methods: ['POST'])]
    #[OA\Post(
        path: '/api/v1/auth/forgot-password',
        operationId: 'requestPasswordReset',
        summary: 'Request a password reset email',
        tags: ['Authentication'],
        parameters: [new OA\Parameter(name: 'lang', in: 'query', description: 'Email language: en or fr', schema: new OA\Schema(type: 'string', enum: ['en', 'fr']))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/PasswordResetRequestInput')),
        responses: [
            new OA\Response(response: 202, description: 'Accepted without revealing whether the account exists'),
            new OA\Response(response: 422, description: 'Invalid email'),
            new OA\Response(response: 429, description: 'Too many reset requests'),
            new OA\Response(response: 503, description: 'The server cannot send e-mails, whoever asks'),
        ],
    )]
    public function requestReset(
        Request $request,
        #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] PasswordResetRequestInput $input,
        PasswordResetQueue $queue,
        TransactionalEmailSender $emails,
        LoggerInterface $logger,
        ApiResponseFactory $responses,
    ): JsonResponse {
        $ip = $request->getClientIp() ?? 'unknown';
        $ipLimit = $this->requestIpLimiter->create($ip)->consume(1);
        $emailKey = hash('sha256', mb_strtolower(trim($input->email)));
        $emailLimit = $this->requestEmailLimiter->create($emailKey)->consume(1);
        if (!$ipLimit->isAccepted() || !$emailLimit->isAccepted()) {
            $retryAt = [];
            if (!$ipLimit->isAccepted()) $retryAt[] = $ipLimit->getRetryAfter()->getTimestamp();
            if (!$emailLimit->isAccepted()) $retryAt[] = $emailLimit->getRetryAfter()->getTimestamp();
            $retryAfter = max(1, max($retryAt) - time());
            return $this->rateLimited($responses, $retryAfter);
        }

        // The same answer for every address: it only depends on the server settings.
        if (!$emails->isReady()) {
            $logger->error('Password reset is unavailable, e-mail is not configured: {settings}. Run app:email:check.', ['settings' => implode(', ', array_keys($emails->problems()))]);

            return $this->noStore($responses->failure([['status' => '503', 'code' => 'email_unavailable', 'message' => 'E-mails cannot be sent at the moment.']], Response::HTTP_SERVICE_UNAVAILABLE));
        }

        $queue->add($input->email, (string) $request->attributes->get('_api_locale', 'en'));

        return $this->noStore($responses->success(['accepted' => true], [], Response::HTTP_ACCEPTED));
    }

    #[Route('/reset-password', name: 'confirm', methods: ['POST'])]
    #[OA\Post(
        path: '/api/v1/auth/reset-password',
        operationId: 'confirmPasswordReset',
        summary: 'Set a new password with a reset token',
        tags: ['Authentication'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/PasswordResetConfirmInput')),
        responses: [
            new OA\Response(response: 200, description: 'Password updated and refresh sessions revoked'),
            new OA\Response(response: 422, description: 'Invalid or expired reset token or password'),
            new OA\Response(response: 429, description: 'Too many reset attempts'),
        ],
    )]
    public function confirmReset(
        Request $request,
        #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] PasswordResetConfirmInput $input,
        PasswordResetService $passwordResets,
        ApiResponseFactory $responses,
    ): JsonResponse {
        $limit = $this->confirmIpLimiter->create($request->getClientIp() ?? 'unknown')->consume(1);
        if (!$limit->isAccepted()) {
            $retryAfter = max(1, $limit->getRetryAfter()->getTimestamp() - time());
            return $this->rateLimited($responses, $retryAfter);
        }

        if (!$passwordResets->confirmReset($input->token, $input->password)) {
            $response = $responses->failure([[
                'status' => (string) Response::HTTP_UNPROCESSABLE_ENTITY,
                'code' => 'password_reset_token_invalid',
                'message' => 'The password reset link is invalid or expired.',
            ]], Response::HTTP_UNPROCESSABLE_ENTITY);
            return $this->noStore($response);
        }

        return $this->noStore($responses->success(['reset' => true]));
    }

    private function rateLimited(ApiResponseFactory $responses, int $retryAfter): JsonResponse
    {
        $response = $responses->failure([[
            'status' => (string) Response::HTTP_TOO_MANY_REQUESTS,
            'code' => 'rate_limit_exceeded',
            'message' => 'Too many password reset requests. Please try again later.',
        ]], Response::HTTP_TOO_MANY_REQUESTS);
        $response->headers->set('Retry-After', (string) $retryAfter);
        return $this->noStore($response);
    }

    private function noStore(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'no-store');
        return $response;
    }
}
