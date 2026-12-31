<?php

namespace App\Controller\Api;

use App\Activity\ActivityContext;
use App\Entity\User;
use App\Exception\AccessManagementException;
use App\Service\ActivityLogReader;
use App\Service\ApiResponseFactory;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Read only: no route changes or removes a line of the log. */
#[Route('/api/v1/admin/activity', name: 'api_v1_admin_activity_')]
#[IsGranted('permission.activity.read', statusCode: Response::HTTP_FORBIDDEN)]
final class AdminActivityController
{
    private const MAX_PAGE_SIZE = 100;

    #[Route('', name: 'list', methods: ['GET'])]
    #[OA\Get(path: '/api/v1/admin/activity', operationId: 'listAdminActivity', summary: 'Read who did what and when', tags: ['Administration'], security: [['Bearer' => []]], parameters: [
        new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)),
        new OA\Parameter(name: 'size', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 50)),
        new OA\Parameter(name: 'person', in: 'query', description: 'team, customer, visitor, system or an e-mail address', schema: new OA\Schema(type: 'string')),
        new OA\Parameter(name: 'type', in: 'query', schema: new OA\Schema(type: 'string', enum: ActivityLogReader::CATEGORIES)),
        new OA\Parameter(name: 'from', in: 'query', schema: new OA\Schema(type: 'string', format: 'date-time')),
        new OA\Parameter(name: 'to', in: 'query', description: 'Excluded', schema: new OA\Schema(type: 'string', format: 'date-time')),
        new OA\Parameter(name: 'q', in: 'query', description: 'Order number, product name or e-mail address', schema: new OA\Schema(type: 'string')),
    ], responses: [new OA\Response(response: 200, description: 'Activity lines, newest first')])]
    public function list(Request $request, ActivityLogReader $log, ActivityContext $context, ApiResponseFactory $responses): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $size = min(self::MAX_PAGE_SIZE, max(1, $request->query->getInt('size', 50)));
        $result = $log->page($request->query->all(), $page, $size);

        return $this->private($responses->success($result + [
            'pages' => (int) ceil($result['total'] / $size),
            'people' => $log->people(),
            // Lets the owner compare this address with their real one: that is how a missing proxy setting is found.
            'viewer' => $context->place() + ['behindUnknownProxy' => $request->headers->has('X-Forwarded-For') && !$request->isFromTrustedProxy()],
        ]));
    }

    #[Route('/export', name: 'export', methods: ['GET'])]
    #[OA\Get(path: '/api/v1/admin/activity/export', operationId: 'exportAdminActivity', summary: 'Read up to 5000 filtered lines at once; the export itself is logged', tags: ['Administration'], security: [['Bearer' => []]], responses: [new OA\Response(response: 200, description: 'Activity lines, newest first')])]
    public function export(Request $request, ActivityLogReader $log, ApiResponseFactory $responses): JsonResponse
    {
        $result = $log->export($request->query->all());

        return $this->private($responses->success($result + ['limit' => ActivityLogReader::EXPORT_LIMIT]));
    }

    #[Route('/sessions', name: 'sessions', methods: ['GET'])]
    #[OA\Get(path: '/api/v1/admin/activity/sessions', operationId: 'listTeamSessions', summary: 'List the open sessions of the team', tags: ['Administration'], security: [['Bearer' => []]], responses: [new OA\Response(response: 200, description: 'Open sessions')])]
    public function sessions(#[CurrentUser] User $user, ActivityLogReader $log, ApiResponseFactory $responses): JsonResponse
    {
        return $this->private($responses->success($log->sessions($user)));
    }

    #[Route('/sessions/{id}', name: 'disconnect', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['DELETE'])]
    #[IsGranted('permission.roles.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Delete(path: '/api/v1/admin/activity/sessions/{id}', operationId: 'disconnectTeamSession', summary: 'Close a session of the team; an access already given lasts up to 15 minutes', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))], responses: [new OA\Response(response: 200, description: 'Session closed'), new OA\Response(response: 403, description: 'This account has more rights than yours'), new OA\Response(response: 404, description: 'Session not found')])]
    public function disconnect(string $id, #[CurrentUser] User $user, ActivityLogReader $log, ApiResponseFactory $responses): JsonResponse
    {
        try {
            if ($log->disconnect($user, strtolower($id))) return $this->private($responses->success(['disconnected' => true]));
        } catch (AccessManagementException $exception) {
            return $this->private($responses->failure([['status' => (string) $exception->httpStatus, 'code' => $exception->errorCode, 'message' => $exception->getMessage()]], $exception->httpStatus));
        }

        return $this->private($responses->failure([['status' => '404', 'code' => 'not_found', 'message' => 'This session is already closed.']], Response::HTTP_NOT_FOUND));
    }

    private function private(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
