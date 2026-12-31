<?php

namespace App\Controller\Api;

use App\Dto\AddRoleMemberInput;
use App\Dto\CreateRoleInput;
use App\Dto\UpdateRoleInput;
use App\Entity\User;
use App\Exception\AccessManagementException;
use App\Service\AccessManagementService;
use App\Service\ApiResponseFactory;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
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
        summary: 'List roles with their access level per section and their number of members',
        tags: ['Administration'],
        security: [['Bearer' => []]],
        parameters: [
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)),
            new OA\Parameter(name: 'size', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 50)),
        ],
        responses: [new OA\Response(response: 200, description: 'Role collection and pagination')],
    )]
    public function list(Request $request, #[CurrentUser] User $actor, AccessManagementService $access, ApiResponseFactory $responses): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $size = min(self::MAX_PAGE_SIZE, max(1, $request->query->getInt('size', 50)));
        $result = $access->listRoles($actor, $page, $size);

        return $this->privateResponse($responses->success($result['items'], ['pagination' => [
            'page' => $page,
            'size' => $size,
            'totalItems' => $result['total'],
            'totalPages' => (int) ceil($result['total'] / $size),
        ]]));
    }

    #[Route('/areas', name: 'areas', methods: ['GET'])]
    #[IsGranted('permission.roles.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(
        path: '/api/v1/admin/roles/areas',
        operationId: 'listAdminAccessAreas',
        summary: 'List the administration sections and the levels the signed-in account may give',
        tags: ['Administration'],
        security: [['Bearer' => []]],
        responses: [new OA\Response(response: 200, description: 'Sections, levels and grantable levels')],
    )]
    public function areas(#[CurrentUser] User $actor, AccessManagementService $access, ApiResponseFactory $responses): JsonResponse
    {
        return $this->privateResponse($responses->success($access->listAreas($actor)));
    }

    #[Route('', name: 'create', methods: ['POST'])]
    #[IsGranted('permission.roles.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Post(
        path: '/api/v1/admin/roles',
        operationId: 'createAdminRole',
        summary: 'Create a role with an access level per section',
        tags: ['Administration'],
        security: [['Bearer' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/CreateRoleInput')),
        responses: [new OA\Response(response: 201, description: 'Role created'), new OA\Response(response: 403, description: 'The signed-in account does not have one of these rights'), new OA\Response(response: 422, description: 'Unknown access level')],
    )]
    public function create(
        #[MapRequestPayload(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] CreateRoleInput $input,
        #[CurrentUser] User $actor,
        AccessManagementService $access,
        ApiResponseFactory $responses,
    ): JsonResponse {
        try {
            $id = $access->createRole($actor, $input);

            return $this->privateResponse($responses->success($access->getRole($actor, $id) ?? [], [], Response::HTTP_CREATED));
        } catch (AccessManagementException $exception) {
            return $this->managementError($responses, $exception);
        }
    }

    #[Route('/{id}', name: 'show', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['GET'])]
    #[IsGranted('permission.roles.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(
        path: '/api/v1/admin/roles/{id}',
        operationId: 'getAdminRole',
        summary: 'Get a role, its access levels and its members',
        tags: ['Administration'],
        security: [['Bearer' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        responses: [new OA\Response(response: 200, description: 'Role details'), new OA\Response(response: 404, description: 'Role not found')],
    )]
    public function show(string $id, #[CurrentUser] User $actor, AccessManagementService $access, ApiResponseFactory $responses): JsonResponse
    {
        $role = $access->getRole($actor, strtolower($id));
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
        summary: 'Update a role name, active state and access levels',
        tags: ['Administration'],
        security: [['Bearer' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/UpdateRoleInput')),
        responses: [new OA\Response(response: 200, description: 'Role updated'), new OA\Response(response: 403, description: 'Role stronger than the signed-in account, or right not held'), new OA\Response(response: 404, description: 'Role not found'), new OA\Response(response: 409, description: 'Changed meanwhile, own access, or last administrator'), new OA\Response(response: 422, description: 'Unknown access level')],
    )]
    public function update(
        string $id,
        #[MapRequestPayload(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] UpdateRoleInput $input,
        #[CurrentUser] User $actor,
        AccessManagementService $access,
        ApiResponseFactory $responses,
    ): JsonResponse {
        try {
            return $this->changedRole($access->updateRole($actor, strtolower($id), $input), $actor, $id, $access, $responses);
        } catch (AccessManagementException $exception) {
            return $this->managementError($responses, $exception);
        }
    }

    #[Route('/{id}/members', name: 'add_member', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['POST'])]
    #[IsGranted('permission.users.assign_roles', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Post(
        path: '/api/v1/admin/roles/{id}/members',
        operationId: 'addAdminRoleMember',
        summary: 'Give a role to an existing account; its other roles are kept',
        tags: ['Administration'],
        security: [['Bearer' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/AddRoleMemberInput')),
        responses: [new OA\Response(response: 200, description: 'Role with its members'), new OA\Response(response: 403, description: 'Right not held by the signed-in account'), new OA\Response(response: 404, description: 'Role or account not found'), new OA\Response(response: 409, description: 'Already a member')],
    )]
    public function addMember(
        string $id,
        #[MapRequestPayload(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] AddRoleMemberInput $input,
        #[CurrentUser] User $actor,
        AccessManagementService $access,
        ApiResponseFactory $responses,
    ): JsonResponse {
        try {
            return $this->changedRole($access->addMember($actor, strtolower($id), $input->email), $actor, $id, $access, $responses);
        } catch (AccessManagementException $exception) {
            return $this->managementError($responses, $exception);
        }
    }

    #[Route('/{id}/members/{userId}', name: 'remove_member', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}', 'userId' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['DELETE'])]
    #[IsGranted('permission.users.assign_roles', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Delete(
        path: '/api/v1/admin/roles/{id}/members/{userId}',
        operationId: 'removeAdminRoleMember',
        summary: 'Remove one role from an account; its other roles are kept',
        tags: ['Administration'],
        security: [['Bearer' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')), new OA\Parameter(name: 'userId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        responses: [new OA\Response(response: 200, description: 'Role with its members'), new OA\Response(response: 403, description: 'Role stronger than the signed-in account'), new OA\Response(response: 404, description: 'Member not found'), new OA\Response(response: 409, description: 'Own access, or last administrator')],
    )]
    public function removeMember(string $id, string $userId, #[CurrentUser] User $actor, AccessManagementService $access, ApiResponseFactory $responses): JsonResponse
    {
        try {
            return $this->changedRole($access->removeMember($actor, strtolower($id), strtolower($userId)), $actor, $id, $access, $responses);
        } catch (AccessManagementException $exception) {
            return $this->managementError($responses, $exception);
        }
    }

    private function changedRole(bool $found, User $actor, string $id, AccessManagementService $access, ApiResponseFactory $responses): JsonResponse
    {
        return $found
            ? $this->privateResponse($responses->success($access->getRole($actor, strtolower($id)) ?? []))
            : $this->privateResponse($responses->failure([['status' => '404', 'code' => 'not_found', 'message' => 'Role or member not found.']], Response::HTTP_NOT_FOUND));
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
