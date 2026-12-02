<?php

namespace App\Controller\Api;

use App\Dto\AccountRegistrationInput;
use App\Dto\EmailVerificationInput;
use App\Dto\PasswordResetRequestInput;
use App\Service\AccountRegistrationService;
use App\Service\ApiResponseFactory;
use OpenApi\Attributes as OA;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/auth', name: 'api_v1_auth_account_')]
final class AccountRegistrationController
{
    public function __construct(
        #[Autowire(service: 'limiter.account_registration_ip')]
        private readonly RateLimiterFactory $registrationIpLimiter,
        #[Autowire(service: 'limiter.account_verification_request_ip')]
        private readonly RateLimiterFactory $verificationRequestIpLimiter,
        #[Autowire(service: 'limiter.account_verification_request_email')]
        private readonly RateLimiterFactory $verificationRequestEmailLimiter,
        #[Autowire(service: 'limiter.account_verification_confirm_ip')]
        private readonly RateLimiterFactory $verificationConfirmIpLimiter,
    ) {
    }

    #[Route('/register', name: 'register', methods: ['POST'])]
    #[OA\Post(
        path: '/api/v1/auth/register',
        operationId: 'registerAccount',
        summary: 'Create an account and send an email verification link',
        tags: ['Authentication'],
        parameters: [new OA\Parameter(name: 'lang', in: 'query', description: 'Email language: en or fr', schema: new OA\Schema(type: 'string', enum: ['en', 'fr']))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/AccountRegistrationInput')),
        responses: [
            new OA\Response(response: 202, description: 'Request accepted without revealing whether the email already belongs to an account'),
            new OA\Response(response: 422, description: 'Invalid email or password'),
            new OA\Response(response: 429, description: 'Too many registration requests'),
        ],
    )]
    public function register(
        Request $request,
        #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] AccountRegistrationInput $input,
        AccountRegistrationService $registration,
        ApiResponseFactory $responses,
    ): JsonResponse {
        $limit = $this->registrationIpLimiter->create($request->getClientIp() ?? 'unknown')->consume(1);
        if (!$limit->isAccepted()) {
            return $this->rateLimited($responses, $limit->getRetryAfter()->getTimestamp());
        }

        $registration->register($input->email, $input->password, (string) $request->attributes->get('_api_locale', 'en'));

        return $this->noStore($responses->success(['accepted' => true, 'status' => 'pending_email_verification'], [], Response::HTTP_ACCEPTED));
    }

    #[Route('/verify-email/request', name: 'verification_request', methods: ['POST'])]
    #[OA\Post(
        path: '/api/v1/auth/verify-email/request',
        operationId: 'requestAccountEmailVerification',
        summary: 'Request another account email verification link',
        tags: ['Authentication'],
        parameters: [new OA\Parameter(name: 'lang', in: 'query', description: 'Email language: en or fr', schema: new OA\Schema(type: 'string', enum: ['en', 'fr']))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/PasswordResetRequestInput')),
        responses: [new OA\Response(response: 202, description: 'Accepted without revealing whether the account exists'), new OA\Response(response: 422, description: 'Invalid email'), new OA\Response(response: 429, description: 'Too many requests')],
    )]
    public function requestVerification(
        Request $request,
        #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] PasswordResetRequestInput $input,
        AccountRegistrationService $registration,
        ApiResponseFactory $responses,
    ): JsonResponse {
        $ip = $request->getClientIp() ?? 'unknown';
        $ipLimit = $this->verificationRequestIpLimiter->create($ip)->consume(1);
        $emailKey = hash('sha256', mb_strtolower(trim($input->email)));
        $emailLimit = $this->verificationRequestEmailLimiter->create($emailKey)->consume(1);
        if (!$ipLimit->isAccepted() || !$emailLimit->isAccepted()) {
            $retryAt = [];
            if (!$ipLimit->isAccepted()) $retryAt[] = $ipLimit->getRetryAfter()->getTimestamp();
            if (!$emailLimit->isAccepted()) $retryAt[] = $emailLimit->getRetryAfter()->getTimestamp();
            return $this->rateLimited($responses, max($retryAt));
        }

        $registration->requestVerification($input->email, (string) $request->attributes->get('_api_locale', 'en'));

        return $this->noStore($responses->success(['accepted' => true], [], Response::HTTP_ACCEPTED));
    }

    #[Route('/verify-email', name: 'verification_confirm', methods: ['POST'])]
    #[OA\Post(
        path: '/api/v1/auth/verify-email',
        operationId: 'confirmAccountEmailVerification',
        summary: 'Verify an account email with a one-time token',
        tags: ['Authentication'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/EmailVerificationInput')),
        responses: [new OA\Response(response: 200, description: 'Email verified'), new OA\Response(response: 422, description: 'Invalid or expired verification token'), new OA\Response(response: 429, description: 'Too many verification attempts')],
    )]
    public function confirmVerification(
        Request $request,
        #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] EmailVerificationInput $input,
        AccountRegistrationService $registration,
        ApiResponseFactory $responses,
    ): JsonResponse {
        $limit = $this->verificationConfirmIpLimiter->create($request->getClientIp() ?? 'unknown')->consume(1);
        if (!$limit->isAccepted()) {
            return $this->rateLimited($responses, $limit->getRetryAfter()->getTimestamp());
        }

        if (!$registration->confirm($input->token)) {
            return $this->noStore($responses->failure([[
                'status' => (string) Response::HTTP_UNPROCESSABLE_ENTITY,
                'code' => 'email_verification_token_invalid',
                'message' => 'The email verification link is invalid or expired.',
            ]], Response::HTTP_UNPROCESSABLE_ENTITY));
        }

        return $this->noStore($responses->success(['verified' => true]));
    }

    private function rateLimited(ApiResponseFactory $responses, int $retryAt): JsonResponse
    {
        $response = $responses->failure([[
            'status' => (string) Response::HTTP_TOO_MANY_REQUESTS,
            'code' => 'rate_limit_exceeded',
            'message' => 'Too many account verification requests. Please try again later.',
        ]], Response::HTTP_TOO_MANY_REQUESTS);
        $response->headers->set('Retry-After', (string) max(1, $retryAt - time()));

        return $this->noStore($response);
    }

    private function noStore(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
