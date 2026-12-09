<?php

namespace App\Controller\Api;

use App\Dto\ChangeAccountPasswordInput;
use App\Dto\ChangeAccountProfileInput;
use App\Entity\User;
use App\Service\AccountRegistrationService;
use App\Service\AccountSettingsService;
use App\Service\ApiResponseFactory;
use OpenApi\Attributes as OA;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[Route('/api/v1/account', name: 'api_v1_account_')]
final class AccountController
{
    public function __construct(private readonly Security $security)
    {
    }

    #[Route('/profile', name: 'profile', methods: ['GET'])]
    #[OA\Get(
        path: '/api/v1/account/profile',
        operationId: 'getAccountProfile',
        summary: 'Read the authenticated customer profile',
        tags: ['Account'],
        security: [['Bearer' => []]],
        responses: [new OA\Response(response: 200, description: 'Account identity and verification state'), new OA\Response(response: 401, description: 'Authentication required')],
    )]
    public function profile(ApiResponseFactory $responses): JsonResponse
    {
        $user = $this->currentUser();
        if ($user === null) {
            return $this->private($responses->failure([['status' => '401', 'code' => 'authentication_required', 'message' => 'Authentication is required.']], Response::HTTP_UNAUTHORIZED));
        }

        return $this->private($responses->success([
            'id' => $user->getId(),
            'email' => $user->getEmail(),
            'pendingEmail' => $user->getPendingEmail(),
            'emailVerifiedAt' => $user->getEmailVerifiedAt()?->format(DATE_ATOM),
            'createdAt' => $user->getCreatedAt()->format(DATE_ATOM),
        ]));
    }

    #[Route('/profile', name: 'update_profile', methods: ['PATCH'])]
    #[OA\Patch(
        path: '/api/v1/account/profile',
        operationId: 'requestAccountEmailChange',
        summary: 'Request an account email change after password confirmation',
        tags: ['Account'],
        security: [['Bearer' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/ChangeAccountProfileInput')),
        responses: [new OA\Response(response: 200, description: 'Email verification requested'), new OA\Response(response: 401, description: 'Authentication required'), new OA\Response(response: 409, description: 'Email already in use'), new OA\Response(response: 422, description: 'Current password is incorrect or input is invalid'), new OA\Response(response: 429, description: 'Too many profile changes')],
    )]
    public function updateProfile(
        Request $request,
        #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] ChangeAccountProfileInput $input,
        AccountSettingsService $settings,
        AccountRegistrationService $registration,
        #[Autowire(service: 'limiter.account_profile_email_ip')] RateLimiterFactory $limiter,
        ApiResponseFactory $responses,
    ): JsonResponse {
        $user = $this->currentUser();
        if ($user === null) {
            return $this->private($responses->failure([['status' => '401', 'code' => 'authentication_required', 'message' => 'Authentication is required.']], Response::HTTP_UNAUTHORIZED));
        }

        $limit = $limiter->create(($request->getClientIp() ?? 'unknown').':'.$user->getId())->consume(1);
        if (!$limit->isAccepted()) {
            $response = $responses->failure([['status' => '429', 'code' => 'rate_limit_exceeded', 'message' => 'Too many profile change requests. Please try again later.']], Response::HTTP_TOO_MANY_REQUESTS);
            $response->headers->set('Retry-After', (string) max(1, $limit->getRetryAfter()->getTimestamp() - time()));
            return $this->private($response);
        }

        $result = $settings->requestEmailChange($user, $input->currentPassword, $input->email);
        if ($result === 'current_password_invalid') {
            return $this->private($responses->failure([['status' => '422', 'code' => $result, 'field' => 'currentPassword', 'message' => 'The current password is incorrect.']], Response::HTTP_UNPROCESSABLE_ENTITY));
        }
        if ($result === 'email_already_in_use') {
            return $this->private($responses->failure([['status' => '409', 'code' => $result, 'field' => 'email', 'message' => 'This email address is already in use.']], Response::HTTP_CONFLICT));
        }
        if ($result === 'changed') {
            $registration->requestPendingEmailVerification($user, (string) $request->attributes->get('_api_locale', 'en'));
        }

        return $this->private($responses->success([
            'emailChangeRequested' => $result === 'changed',
            'email' => $user->getEmail(),
            'pendingEmail' => $user->getPendingEmail(),
        ]));
    }

    #[Route('/permissions', name: 'permissions', methods: ['GET'])]
    #[OA\Get(
        path: '/api/v1/account/permissions',
        operationId: 'getCurrentAccountPermissions',
        summary: 'List active permission codes assigned to the authenticated account',
        tags: ['Account'],
        security: [['Bearer' => []]],
        responses: [new OA\Response(response: 200, description: 'Active effective permission codes'), new OA\Response(response: 401, description: 'Authentication required')],
    )]
    public function permissions(ApiResponseFactory $responses): JsonResponse
    {
        $user = $this->currentUser();
        if ($user === null) {
            return $this->private($responses->failure([['status' => '401', 'code' => 'authentication_required', 'message' => 'Authentication is required.']], Response::HTTP_UNAUTHORIZED));
        }

        return $this->private($responses->success(['permissions' => $user->getActivePermissionCodes()]));
    }

    #[Route('/password', name: 'change_password', methods: ['PATCH'])]
    #[OA\Patch(
        path: '/api/v1/account/password',
        operationId: 'changeAccountPassword',
        summary: 'Change the authenticated customer password',
        tags: ['Account'],
        security: [['Bearer' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/ChangeAccountPasswordInput')),
        responses: [new OA\Response(response: 200, description: 'Password changed; all refresh sessions revoked'), new OA\Response(response: 401, description: 'Authentication required'), new OA\Response(response: 422, description: 'Current password is incorrect or input is invalid')],
    )]
    public function changePassword(
        #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] ChangeAccountPasswordInput $input,
        AccountSettingsService $settings,
        ApiResponseFactory $responses,
    ): JsonResponse {
        $user = $this->currentUser();
        if ($user === null) {
            return $this->private($responses->failure([['status' => '401', 'code' => 'authentication_required', 'message' => 'Authentication is required.']], Response::HTTP_UNAUTHORIZED));
        }

        if (!$settings->changePassword($user, $input->currentPassword, $input->newPassword)) {
            return $this->private($responses->failure([['status' => '422', 'code' => 'current_password_invalid', 'field' => 'currentPassword', 'message' => 'The current password is incorrect.']], Response::HTTP_UNPROCESSABLE_ENTITY));
        }

        return $this->private($responses->success(['passwordChanged' => true]));
    }

    private function currentUser(): ?User
    {
        $user = $this->security->getUser();
        return $user instanceof User ? $user : null;
    }

    private function private(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }
}
