<?php

namespace App\Controller\Api;

use App\Dto\SetUserRolesInput;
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

#[Route('/api/v1/admin/users', name: 'api_v1_admin_users_')]
final class AdminUserRoleController
{
    private const MAX_PAGE_SIZE = 100;

    #[Route('', name: 'list_team', methods: ['GET'])]
    #[IsGranted('permission.users.assign_roles', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(
        path: '/api/v1/admin/users',
        operationId: 'listAdminTeamMembers',
        summary: 'List accounts that have one or more assigned roles',
        tags: ['Administration'],
        security: [['Bearer' => []]],
        parameters: [
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)),
            new OA\Parameter(name: 'size', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 50)),
        ],
        responses: [new OA\Response(response: 200, description: 'Team members and their assigned roles')],
    )]
    public function list(Request $request, AccessManagementService $access, ApiResponseFactory $responses): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $size = min(self::MAX_PAGE_SIZE, max(1, $request->query->getInt('size', 50)));
        $result = $access->listTeamMembers($page, $size);

        return $this->privateResponse($responses->success($result['items'], ['pagination' => [
            'page' => $page,
            'size' => $size,
            'totalItems' => $result['total'],
            'totalPages' => (int) ceil($result['total'] / $size),
        ]]));
    }

    #[Route('/{id}', name: 'get_team_member', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['GET'])]
    #[IsGranted('permission.users.assign_roles', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(
        path: '/api/v1/admin/users/{id}',
        operationId: 'getAdminTeamMember',
        summary: 'Get one account with its assigned roles',
        tags: ['Administration'],
        security: [['Bearer' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        responses: [new OA\Response(response: 200, description: 'Team member'), new OA\Response(response: 404, description: 'Team member not found')],
    )]
    public function get(string $id, AccessManagementService $access, ApiResponseFactory $responses): JsonResponse
    {
        $member = $access->getTeamMember(strtolower($id));
        if ($member === null) {
            return $this->privateResponse($responses->failure([['status' => '404', 'code' => 'not_found', 'message' => 'Team member not found.']], Response::HTTP_NOT_FOUND));
        }

        return $this->privateResponse($responses->success($member));
    }

    #[Route('/lookup', name: 'lookup', methods: ['GET'])]
    #[IsGranted('permission.users.assign_roles', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(
        path: '/api/v1/admin/users/lookup',
        operationId: 'lookupAdminUserForRoleAssignment',
        summary: 'Find a user account by email before replacing its roles',
        tags: ['Administration'],
        security: [['Bearer' => []]],
        parameters: [new OA\Parameter(name: 'email', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'email'))],
        responses: [new OA\Response(response: 200, description: 'Account and its current roles'), new OA\Response(response: 404, description: 'Account not found'), new OA\Response(response: 422, description: 'Invalid email')],
    )]
    public function lookup(Request $request, AccessManagementService $access, ApiResponseFactory $responses): JsonResponse
    {
        $email = trim((string) $request->query->get('email', ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->privateResponse($responses->failure([['status' => '422', 'code' => 'invalid_email', 'message' => 'Enter a valid account email address.']], Response::HTTP_UNPROCESSABLE_ENTITY));
        }

        $account = $access->findAccountByEmail($email);
        if ($account === null) {
            return $this->privateResponse($responses->failure([['status' => '404', 'code' => 'not_found', 'message' => 'Account not found.']], Response::HTTP_NOT_FOUND));
        }

        return $this->privateResponse($responses->success($account));
    }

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
        responses: [new OA\Response(response: 200, description: 'User role assignments replaced'), new OA\Response(response: 404, description: 'User not found'), new OA\Response(response: 403, description: 'Role stronger than the signed-in account'), new OA\Response(response: 409, description: 'Changed meanwhile, own access, or last administrator'), new OA\Response(response: 422, description: 'Unknown/inactive role or more than 100 roles')],
    )]
    public function replaceRoles(
        string $id,
        #[MapRequestPayload(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] SetUserRolesInput $input,
        #[CurrentUser] User $actor,
        AccessManagementService $access,
        ApiResponseFactory $responses,
    ): JsonResponse {
        try {
            $user = $access->replaceUserRoles($actor, strtolower($id), $input);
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
