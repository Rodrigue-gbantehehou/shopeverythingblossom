<?php

namespace App\Controller\Api;

use App\Dto\ChangeAccountPasswordInput;
use App\Entity\User;
use App\Service\AccountSettingsService;
use App\Service\ApiResponseFactory;
use OpenApi\Attributes as OA;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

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
            'emailVerifiedAt' => $user->getEmailVerifiedAt()?->format(DATE_ATOM),
            'createdAt' => $user->getCreatedAt()->format(DATE_ATOM),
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
