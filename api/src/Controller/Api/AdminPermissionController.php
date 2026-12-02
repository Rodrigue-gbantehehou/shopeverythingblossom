<?php

namespace App\Controller\Api;

use App\Dto\CreatePermissionInput;
use App\Dto\UpdatePermissionInput;
use App\Exception\AccessManagementException;
use App\Service\AccessManagementService;
use App\Service\ApiResponseFactory;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin/permissions', name: 'api_v1_admin_permissions_')]
final class AdminPermissionController
{
    private const MAX_PAGE_SIZE = 100;

    #[Route('', name: 'list', methods: ['GET'])]
    #[IsGranted('permission.permissions.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(
        path: '/api/v1/admin/permissions',
        operationId: 'listAdminPermissions',
        summary: 'List configurable module/action permissions',
        tags: ['Administration'],
        security: [['Bearer' => []]],
        parameters: [
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)),
            new OA\Parameter(name: 'size', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 50)),
        ],
        responses: [new OA\Response(response: 200, description: 'Permission collection and pagination')],
    )]
    public function list(Request $request, AccessManagementService $access, ApiResponseFactory $responses): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $size = min(self::MAX_PAGE_SIZE, max(1, $request->query->getInt('size', 50)));
        $result = $access->listPermissions($page, $size);

        return $this->privateResponse($responses->success($result['items'], ['pagination' => [
            'page' => $page,
            'size' => $size,
            'totalItems' => $result['total'],
            'totalPages' => (int) ceil($result['total'] / $size),
        ]]));
    }

    #[Route('', name: 'create', methods: ['POST'])]
    #[IsGranted('permission.permissions.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Post(
        path: '/api/v1/admin/permissions',
        operationId: 'createAdminPermission',
        summary: 'Create a configurable module/action permission',
        tags: ['Administration'],
        security: [['Bearer' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/CreatePermissionInput')),
        responses: [new OA\Response(response: 201, description: 'Permission created'), new OA\Response(response: 409, description: 'Permission already exists'), new OA\Response(response: 422, description: 'Validation error')],
    )]
    public function create(
        #[MapRequestPayload(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] CreatePermissionInput $input,
        AccessManagementService $access,
        ApiResponseFactory $responses,
    ): JsonResponse {
        try {
            $permission = $access->createPermission($input);
            return $this->privateResponse($responses->success($access->serializePermission($permission), [], Response::HTTP_CREATED));
        } catch (AccessManagementException $exception) {
            return $this->managementError($responses, $exception);
        }
    }

    #[Route('/{id}', name: 'update', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['PUT'])]
    #[IsGranted('permission.permissions.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Put(
        path: '/api/v1/admin/permissions/{id}',
        operationId: 'updateAdminPermission',
        summary: 'Update a permission label or active state',
        tags: ['Administration'],
        security: [['Bearer' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/UpdatePermissionInput')),
        responses: [new OA\Response(response: 200, description: 'Permission updated'), new OA\Response(response: 404, description: 'Permission not found'), new OA\Response(response: 422, description: 'Validation error')],
    )]
    public function update(
        string $id,
        #[MapRequestPayload(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] UpdatePermissionInput $input,
        AccessManagementService $access,
        ApiResponseFactory $responses,
    ): JsonResponse {
        $permission = $access->updatePermission(strtolower($id), $input);
        if ($permission === null) {
            return $this->privateResponse($responses->failure([['status' => '404', 'code' => 'not_found', 'message' => 'Permission not found.']], Response::HTTP_NOT_FOUND));
        }

        return $this->privateResponse($responses->success($access->serializePermission($permission)));
    }

    private function managementError(ApiResponseFactory $responses, AccessManagementException $exception): JsonResponse
    {
        return $this->privateResponse($responses->failure([[
            'status' => (string) $exception->httpStatus,
            'code' => $exception->errorCode,
            'message' => $exception->getMessage(),
        ]], $exception->httpStatus));
    }

    private function privateResponse(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }
}
