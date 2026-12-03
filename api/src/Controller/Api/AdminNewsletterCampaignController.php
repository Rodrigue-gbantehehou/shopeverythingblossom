<?php

namespace App\Controller\Api;

use App\Dto\SaveNewsletterCampaignInput;
use App\Service\ApiResponseFactory;
use App\Service\NewsletterCampaignDraftService;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin/newsletter/campaigns', name: 'api_v1_admin_newsletter_campaigns_')]
final class AdminNewsletterCampaignController
{
    #[Route('', name: 'list', methods: ['GET'])]
    #[IsGranted('permission.newsletter.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(path: '/api/v1/admin/newsletter/campaigns', operationId: 'listAdminNewsletterCampaignDrafts', summary: 'List newsletter campaign drafts', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)), new OA\Parameter(name: 'size', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 50))], responses: [new OA\Response(response: 200, description: 'Draft campaigns. No send operation is available.')])]
    public function list(Request $request, NewsletterCampaignDraftService $campaigns, ApiResponseFactory $responses): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $size = min(100, max(1, $request->query->getInt('size', 50)));
        $result = $campaigns->list($page, $size);
        return $this->privateResponse($responses->success($result['items'], ['pagination' => ['page' => $page, 'size' => $size, 'totalItems' => $result['total'], 'totalPages' => (int) ceil($result['total'] / $size)]]));
    }

    #[Route('', name: 'create', methods: ['POST'])]
    #[IsGranted('permission.newsletter.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Post(path: '/api/v1/admin/newsletter/campaigns', operationId: 'createAdminNewsletterCampaignDraft', summary: 'Create a newsletter campaign draft', description: 'Creates a non-sendable draft. This API intentionally provides no sending action.', tags: ['Administration'], security: [['Bearer' => []]], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/SaveNewsletterCampaignInput')), responses: [new OA\Response(response: 201, description: 'Draft created'), new OA\Response(response: 422, description: 'Invalid translations')])]
    public function create(#[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] SaveNewsletterCampaignInput $input, NewsletterCampaignDraftService $campaigns, ApiResponseFactory $responses): JsonResponse
    {
        try { return $this->privateResponse($responses->success($campaigns->create($input), [], Response::HTTP_CREATED)); }
        catch (\InvalidArgumentException $exception) { return $this->privateResponse($responses->failure([['status' => '422', 'code' => 'invalid_campaign_translation', 'message' => $exception->getMessage(), 'field' => 'translations']], 422)); }
    }

    #[Route('/{id}', name: 'update', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['PUT'])]
    #[IsGranted('permission.newsletter.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Put(path: '/api/v1/admin/newsletter/campaigns/{id}', operationId: 'updateAdminNewsletterCampaignDraft', summary: 'Update a newsletter campaign draft', description: 'Updates a non-sendable draft. This API intentionally provides no sending action.', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/SaveNewsletterCampaignInput')), responses: [new OA\Response(response: 200, description: 'Draft updated'), new OA\Response(response: 404, description: 'Draft not found'), new OA\Response(response: 422, description: 'Invalid translations')])]
    public function update(string $id, #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] SaveNewsletterCampaignInput $input, NewsletterCampaignDraftService $campaigns, ApiResponseFactory $responses): JsonResponse
    {
        try {
            $campaign = $campaigns->update(strtolower($id), $input);
            return $this->privateResponse($campaign === null ? $responses->failure([['status' => '404', 'code' => 'not_found', 'message' => 'Campaign draft not found.']], 404) : $responses->success($campaign));
        } catch (\InvalidArgumentException $exception) { return $this->privateResponse($responses->failure([['status' => '422', 'code' => 'invalid_campaign_translation', 'message' => $exception->getMessage(), 'field' => 'translations']], 422)); }
    }

    #[Route('/{id}/preview', name: 'preview', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['GET'])]
    #[IsGranted('permission.newsletter.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(path: '/api/v1/admin/newsletter/campaigns/{id}/preview', operationId: 'previewAdminNewsletterCampaignAudience', summary: 'Preview eligible newsletter recipient counts', description: 'Counts only confirmed subscribers who have not unsubscribed. Returns counts by locale and never returns recipient addresses. Preview does not send email.', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))], responses: [new OA\Response(response: 200, description: 'No-send audience count preview'), new OA\Response(response: 404, description: 'Draft not found')])]
    public function preview(string $id, NewsletterCampaignDraftService $campaigns, ApiResponseFactory $responses): JsonResponse
    {
        $preview = $campaigns->preview(strtolower($id));
        return $this->privateResponse($preview === null ? $responses->failure([['status' => '404', 'code' => 'not_found', 'message' => 'Campaign draft not found.']], 404) : $responses->success($preview));
    }

    private function privateResponse(JsonResponse $response): JsonResponse { $response->headers->set('Cache-Control', 'private, no-store'); return $response; }
}
