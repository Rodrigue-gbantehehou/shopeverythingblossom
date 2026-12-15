<?php

namespace App\Controller\Api;

use App\Dto\SaveProductInput;
use App\Exception\CatalogManagementException;
use App\Service\ApiResponseFactory;
use App\Service\ProductManagementService;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin/products', name: 'api_v1_admin_products_')]
final class AdminProductController
{
    private const MAX_PAGE_SIZE = 100;

    #[Route('', name: 'list', methods: ['GET'])]
    #[IsGranted('permission.catalog.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(
        path: '/api/v1/admin/products',
        operationId: 'listAdminProducts',
        summary: 'List products including inactive entries',
        tags: ['Administration'],
        security: [['Bearer' => []]],
        parameters: [
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)),
            new OA\Parameter(name: 'size', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 50)),
        ],
        responses: [new OA\Response(response: 200, description: 'Product collection and pagination')],
    )]
    public function list(Request $request, ProductManagementService $products, ApiResponseFactory $responses): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $size = min(self::MAX_PAGE_SIZE, max(1, $request->query->getInt('size', 50)));
        $result = $products->list($page, $size);

        return $this->privateResponse($responses->success($result['items'], ['pagination' => [
            'page' => $page,
            'size' => $size,
            'totalItems' => $result['total'],
            'totalPages' => (int) ceil($result['total'] / $size),
        ]]));
    }

    #[Route('', name: 'create', methods: ['POST'])]
    #[IsGranted('permission.catalog.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Post(
        path: '/api/v1/admin/products',
        operationId: 'createAdminProduct',
        summary: 'Create a product with English and optional French content',
        tags: ['Administration'],
        security: [['Bearer' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/SaveProductInput')),
        responses: [new OA\Response(response: 201, description: 'Product created'), new OA\Response(response: 409, description: 'Slug or barcode already exists'), new OA\Response(response: 422, description: 'Invalid category or translation')],
    )]
    public function create(
        #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] SaveProductInput $input,
        ProductManagementService $products,
        ApiResponseFactory $responses,
    ): JsonResponse {
        try {
            return $this->privateResponse($responses->success($products->create($input), [], Response::HTTP_CREATED));
        } catch (CatalogManagementException $exception) {
            return $this->managementError($responses, $exception);
        }
    }

    #[Route('/{id}', name: 'show', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['GET'])]
    #[IsGranted('permission.catalog.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(
        path: '/api/v1/admin/products/{id}',
        operationId: 'getAdminProduct',
        summary: 'Get a product with translations, categories, price and stock',
        tags: ['Administration'],
        security: [['Bearer' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        responses: [new OA\Response(response: 200, description: 'Product details'), new OA\Response(response: 404, description: 'Product not found')],
    )]
    public function show(string $id, ProductManagementService $products, ApiResponseFactory $responses): JsonResponse
    {
        $product = $products->get(strtolower($id));
        if ($product === null) {
            return $this->notFound($responses);
        }

        return $this->privateResponse($responses->success($product));
    }

    #[Route('/{id}', name: 'update', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['PUT'])]
    #[IsGranted('permission.catalog.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Put(
        path: '/api/v1/admin/products/{id}',
        operationId: 'updateAdminProduct',
        summary: 'Replace product metadata, state, categories and translations',
        tags: ['Administration'],
        security: [['Bearer' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/SaveProductInput')),
        responses: [new OA\Response(response: 200, description: 'Product updated'), new OA\Response(response: 404, description: 'Product not found'), new OA\Response(response: 409, description: 'Slug or barcode already exists'), new OA\Response(response: 422, description: 'Invalid category or translation')],
    )]
    public function update(
        string $id,
        #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] SaveProductInput $input,
        ProductManagementService $products,
        ApiResponseFactory $responses,
    ): JsonResponse {
        try {
            $product = $products->update(strtolower($id), $input);
        } catch (CatalogManagementException $exception) {
            return $this->managementError($responses, $exception);
        }
        if ($product === null) {
            return $this->notFound($responses);
        }

        return $this->privateResponse($responses->success($product));
    }

    #[Route('/{id}/stock', name: 'stock', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['PATCH'])]
    #[IsGranted('permission.catalog.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Patch(
        path: '/api/v1/admin/products/{id}/stock',
        operationId: 'updateAdminProductStock',
        summary: 'Set the stock quantity of a product',
        tags: ['Administration'],
        security: [['Bearer' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['stockQuantity'], properties: [new OA\Property(property: 'stockQuantity', type: 'integer', minimum: 0)])),
        responses: [new OA\Response(response: 200, description: 'Stock updated'), new OA\Response(response: 404, description: 'Product not found'), new OA\Response(response: 422, description: 'Invalid quantity')],
    )]
    public function updateStock(string $id, Request $request, ProductManagementService $products, ApiResponseFactory $responses): JsonResponse
    {
        try {
            $payload = json_decode($request->getContent(), true, 8, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $payload = null;
        }
        $quantity = is_array($payload) ? ($payload['stockQuantity'] ?? null) : null;
        if (!is_int($quantity)) {
            return $this->managementError($responses, new CatalogManagementException('invalid_stock_quantity', 'Send stockQuantity as a whole number.', 422, 'stockQuantity'));
        }
        try {
            $product = $products->updateStock(strtolower($id), $quantity);
        } catch (CatalogManagementException $exception) {
            return $this->managementError($responses, $exception);
        }
        if ($product === null) {
            return $this->notFound($responses);
        }

        return $this->privateResponse($responses->success($product));
    }

    private function managementError(ApiResponseFactory $responses, CatalogManagementException $exception): JsonResponse
    {
        $error = [
            'status' => (string) $exception->httpStatus,
            'code' => $exception->errorCode,
            'message' => $exception->getMessage(),
        ];
        if ($exception->field !== null) {
            $error['field'] = $exception->field;
        }

        return $this->privateResponse($responses->failure([$error], $exception->httpStatus));
    }

    private function notFound(ApiResponseFactory $responses): JsonResponse
    {
        return $this->privateResponse($responses->failure([[
            'status' => '404',
            'code' => 'not_found',
            'message' => 'Product not found.',
        ]], Response::HTTP_NOT_FOUND));
    }

    private function privateResponse(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }
}
