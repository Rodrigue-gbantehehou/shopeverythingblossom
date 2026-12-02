<?php

namespace App\Controller\Api;

use App\Dto\CreateRoleInput;
use App\Dto\UpdateRoleInput;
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

#[Route('/api/v1/admin/roles', name: 'api_v1_admin_roles_')]
final class AdminRoleController
{
    private const MAX_PAGE_SIZE = 100;

    #[Route('', name: 'list', methods: ['GET'])]
    #[IsGranted('permission.roles.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(
        path: '/api/v1/admin/roles',
        operationId: 'listAdminRoles',
        summary: 'List configurable roles and their permissions',
        tags: ['Administration'],
        security: [['Bearer' => []]],
        parameters: [
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)),
            new OA\Parameter(name: 'size', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 50)),
        ],
        responses: [new OA\Response(response: 200, description: 'Role collection and pagination')],
    )]
    public function list(Request $request, AccessManagementService $access, ApiResponseFactory $responses): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $size = min(self::MAX_PAGE_SIZE, max(1, $request->query->getInt('size', 50)));
        $result = $access->listRoles($page, $size);

        return $this->privateResponse($responses->success($result['items'], ['pagination' => [
            'page' => $page,
            'size' => $size,
            'totalItems' => $result['total'],
            'totalPages' => (int) ceil($result['total'] / $size),
        ]]));
    }

    #[Route('', name: 'create', methods: ['POST'])]
    #[IsGranted('permission.roles.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Post(
        path: '/api/v1/admin/roles',
        operationId: 'createAdminRole',
        summary: 'Create a role with selected permissions',
        tags: ['Administration'],
        security: [['Bearer' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/CreateRoleInput')),
        responses: [new OA\Response(response: 201, description: 'Role created'), new OA\Response(response: 409, description: 'Role code already exists'), new OA\Response(response: 422, description: 'Unknown or inactive permission')],
    )]
    public function create(
        #[MapRequestPayload(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] CreateRoleInput $input,
        AccessManagementService $access,
        ApiResponseFactory $responses,
    ): JsonResponse {
        try {
            $role = $access->createRole($input);
            return $this->privateResponse($responses->success($access->serializeRole($role), [], Response::HTTP_CREATED));
        } catch (AccessManagementException $exception) {
            return $this->managementError($responses, $exception);
        }
    }

    #[Route('/{id}', name: 'show', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['GET'])]
    #[IsGranted('permission.roles.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(
        path: '/api/v1/admin/roles/{id}',
        operationId: 'getAdminRole',
        summary: 'Get a role and its permissions',
        tags: ['Administration'],
        security: [['Bearer' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        responses: [new OA\Response(response: 200, description: 'Role details'), new OA\Response(response: 404, description: 'Role not found')],
    )]
    public function show(string $id, AccessManagementService $access, ApiResponseFactory $responses): JsonResponse
    {
        $role = $access->getRole(strtolower($id));
        if ($role === null) {
            return $this->privateResponse($responses->failure([['status' => '404', 'code' => 'not_found', 'message' => 'Role not found.']], Response::HTTP_NOT_FOUND));
        }
        return $this->privateResponse($responses->success($role));
    }

    #[Route('/{id}', name: 'update', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['PUT'])]
    #[IsGranted('permission.roles.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Put(
        path: '/api/v1/admin/roles/{id}',
        operationId: 'updateAdminRole',
        summary: 'Update a role name, active state and selected permissions',
        tags: ['Administration'],
        security: [['Bearer' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/UpdateRoleInput')),
        responses: [new OA\Response(response: 200, description: 'Role updated'), new OA\Response(response: 404, description: 'Role not found'), new OA\Response(response: 422, description: 'Unknown or inactive permission')],
    )]
    public function update(
        string $id,
        #[MapRequestPayload(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] UpdateRoleInput $input,
        AccessManagementService $access,
        ApiResponseFactory $responses,
    ): JsonResponse {
        try {
            $role = $access->updateRole(strtolower($id), $input);
        } catch (AccessManagementException $exception) {
            return $this->managementError($responses, $exception);
        }
        if ($role === null) {
            return $this->privateResponse($responses->failure([['status' => '404', 'code' => 'not_found', 'message' => 'Role not found.']], Response::HTTP_NOT_FOUND));
        }

        $roleData = $access->getRole($role->getId());
        return $this->privateResponse($responses->success($roleData ?? []));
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
