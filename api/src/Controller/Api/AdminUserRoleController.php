<?php

namespace App\Controller\Api;

use App\Dto\SetUserRolesInput;
use App\Exception\AccessManagementException;
use App\Service\AccessManagementService;
use App\Service\ApiResponseFactory;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin/users', name: 'api_v1_admin_users_')]
final class AdminUserRoleController
{
    #[Route('/{id}/roles', name: 'replace_roles', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['PUT'])]
    #[IsGranted('permission.users.assign_roles', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Put(
        path: '/api/v1/admin/users/{id}/roles',
        operationId: 'replaceAdminUserRoles',
        summary: 'Replace all roles assigned to a user',
        tags: ['Administration'],
        security: [['Bearer' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/SetUserRolesInput')),
        responses: [new OA\Response(response: 200, description: 'User role assignments replaced'), new OA\Response(response: 404, description: 'User not found'), new OA\Response(response: 422, description: 'Unknown/inactive role or more than 100 roles')],
    )]
    public function replaceRoles(
        string $id,
        #[MapRequestPayload(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] SetUserRolesInput $input,
        AccessManagementService $access,
        ApiResponseFactory $responses,
    ): JsonResponse {
        try {
            $user = $access->replaceUserRoles(strtolower($id), $input->roleIds);
        } catch (AccessManagementException $exception) {
            return $this->privateResponse($responses->failure([[
                'status' => (string) $exception->httpStatus,
                'code' => $exception->errorCode,
                'message' => $exception->getMessage(),
            ]], $exception->httpStatus));
        }

        if ($user === null) {
            return $this->privateResponse($responses->failure([['status' => '404', 'code' => 'not_found', 'message' => 'User not found.']], Response::HTTP_NOT_FOUND));
        }

        return $this->privateResponse($responses->success($user));
    }

    private function privateResponse(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }
}
