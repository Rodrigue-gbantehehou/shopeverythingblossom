<?php

namespace App\Controller\Api;

use App\Dto\SaveProductPromotionInput;
use App\Exception\ProductPromotionException;
use App\Service\ApiResponseFactory;
use App\Service\ProductPromotionManagementService;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin/promotions', name: 'api_v1_admin_promotions_')]
final class AdminProductPromotionController
{
    #[Route('', name: 'list', methods: ['GET'])]
    #[IsGranted('permission.catalog.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(path: '/api/v1/admin/promotions', operationId: 'listAdminProductPromotions', summary: 'List scheduled product variant promotions', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)), new OA\Parameter(name: 'size', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 50))], responses: [new OA\Response(response: 200, description: 'Product promotion collection')])]
    public function list(Request $request, ProductPromotionManagementService $promotions, ApiResponseFactory $responses): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $size = min(100, max(1, $request->query->getInt('size', 50)));
        $result = $promotions->list($page, $size);
        return $this->privateResponse($responses->success($result['items'], ['pagination' => ['page' => $page, 'size' => $size, 'totalItems' => $result['total'], 'totalPages' => (int) ceil($result['total'] / $size)]]));
    }

    #[Route('', name: 'create', methods: ['POST'])]
    #[IsGranted('permission.catalog.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Post(path: '/api/v1/admin/promotions', operationId: 'createAdminProductPromotion', summary: 'Schedule a discount for a product variant', tags: ['Administration'], security: [['Bearer' => []]], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/SaveProductPromotionInput')), responses: [new OA\Response(response: 201, description: 'Promotion created'), new OA\Response(response: 404, description: 'Variant not found'), new OA\Response(response: 409, description: 'Another active promotion overlaps this period'), new OA\Response(response: 422, description: 'Invalid promotion')])]
    public function create(#[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] SaveProductPromotionInput $input, ProductPromotionManagementService $promotions, ApiResponseFactory $responses): JsonResponse
    {
        try { return $this->privateResponse($responses->success($promotions->create($input), [], Response::HTTP_CREATED)); }
        catch (ProductPromotionException $exception) { return $this->managementError($responses, $exception); }
    }

    #[Route('/{id}', name: 'show', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['GET'])]
    #[IsGranted('permission.catalog.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(path: '/api/v1/admin/promotions/{id}', operationId: 'getAdminProductPromotion', summary: 'Get a scheduled product promotion', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))], responses: [new OA\Response(response: 200, description: 'Promotion'), new OA\Response(response: 404, description: 'Promotion not found')])]
    public function show(string $id, ProductPromotionManagementService $promotions, ApiResponseFactory $responses): JsonResponse
    {
        $promotion = $promotions->get(strtolower($id));
        return $this->privateResponse($promotion === null ? $this->notFound($responses) : $responses->success($promotion));
    }

    #[Route('/{id}', name: 'update', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['PUT'])]
    #[IsGranted('permission.catalog.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Put(path: '/api/v1/admin/promotions/{id}', operationId: 'updateAdminProductPromotion', summary: 'Replace a scheduled product promotion', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/SaveProductPromotionInput')), responses: [new OA\Response(response: 200, description: 'Promotion updated'), new OA\Response(response: 404, description: 'Promotion or variant not found'), new OA\Response(response: 409, description: 'Another active promotion overlaps this period'), new OA\Response(response: 422, description: 'Invalid promotion')])]
    public function update(string $id, #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] SaveProductPromotionInput $input, ProductPromotionManagementService $promotions, ApiResponseFactory $responses): JsonResponse
    {
        try {
            $promotion = $promotions->update(strtolower($id), $input);
            return $this->privateResponse($promotion === null ? $this->notFound($responses) : $responses->success($promotion));
        } catch (ProductPromotionException $exception) { return $this->managementError($responses, $exception); }
    }

    private function managementError(ApiResponseFactory $responses, ProductPromotionException $exception): JsonResponse
    {
        $error = ['status' => (string) $exception->httpStatus, 'code' => $exception->errorCode, 'message' => $exception->getMessage()];
        if ($exception->field !== null) $error['field'] = $exception->field;
        return $this->privateResponse($responses->failure([$error], $exception->httpStatus));
    }

    private function notFound(ApiResponseFactory $responses): JsonResponse
    {
        return $responses->failure([['status' => '404', 'code' => 'not_found', 'message' => 'Promotion not found.']], Response::HTTP_NOT_FOUND);
    }

    private function privateResponse(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }
}
