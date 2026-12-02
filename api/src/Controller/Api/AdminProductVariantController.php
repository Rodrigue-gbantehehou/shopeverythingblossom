<?php

namespace App\Controller\Api;

use App\Dto\AdjustInventoryInput;
use App\Dto\SaveProductVariantInput;
use App\Exception\CatalogManagementException;
use App\Service\ApiResponseFactory;
use App\Service\ProductVariantManagementService;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class AdminProductVariantController
{
    #[Route('/api/v1/admin/products/{productId}/variants', name: 'api_v1_admin_product_variants_create', requirements: ['productId' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['POST'])]
    #[IsGranted('permission.catalog.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Post(
        path: '/api/v1/admin/products/{productId}/variants',
        operationId: 'createAdminProductVariant',
        summary: 'Create a priced product variant with zero starting stock',
        tags: ['Administration'],
        security: [['Bearer' => []]],
        parameters: [new OA\Parameter(name: 'productId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/SaveProductVariantInput')),
        responses: [new OA\Response(response: 201, description: 'Variant created'), new OA\Response(response: 404, description: 'Product not found'), new OA\Response(response: 409, description: 'SKU already exists')],
    )]
    public function create(
        string $productId,
        #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] SaveProductVariantInput $input,
        ProductVariantManagementService $variants,
        ApiResponseFactory $responses,
    ): JsonResponse {
        try {
            return $this->privateResponse($responses->success($variants->create(strtolower($productId), $input), [], Response::HTTP_CREATED));
        } catch (CatalogManagementException $exception) {
            return $this->managementError($responses, $exception);
        }
    }

    #[Route('/api/v1/admin/variants/{id}', name: 'api_v1_admin_product_variants_update', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['PUT'])]
    #[IsGranted('permission.catalog.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Put(
        path: '/api/v1/admin/variants/{id}',
        operationId: 'updateAdminProductVariant',
        summary: 'Replace a variant SKU, options, price, currency and active state',
        tags: ['Administration'],
        security: [['Bearer' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/SaveProductVariantInput')),
        responses: [new OA\Response(response: 200, description: 'Variant updated'), new OA\Response(response: 404, description: 'Variant not found'), new OA\Response(response: 409, description: 'SKU already exists')],
    )]
    public function update(
        string $id,
        #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] SaveProductVariantInput $input,
        ProductVariantManagementService $variants,
        ApiResponseFactory $responses,
    ): JsonResponse {
        try {
            $variant = $variants->update(strtolower($id), $input);
        } catch (CatalogManagementException $exception) {
            return $this->managementError($responses, $exception);
        }
        if ($variant === null) {
            return $this->notFound($responses, 'Variant not found.');
        }

        return $this->privateResponse($responses->success($variant));
    }

    #[Route('/api/v1/admin/variants/{id}/inventory-adjustments', name: 'api_v1_admin_product_variants_inventory_adjustment', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['POST'])]
    #[IsGranted('permission.catalog.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Post(
        path: '/api/v1/admin/variants/{id}/inventory-adjustments',
        operationId: 'adjustAdminProductVariantInventory',
        summary: 'Adjust on-hand inventory and create an immutable movement record',
        tags: ['Administration'],
        security: [['Bearer' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/AdjustInventoryInput')),
        responses: [new OA\Response(response: 200, description: 'Inventory updated'), new OA\Response(response: 404, description: 'Variant not found'), new OA\Response(response: 409, description: 'Adjustment would reduce stock below reservations')],
    )]
    public function adjustInventory(
        string $id,
        #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] AdjustInventoryInput $input,
        ProductVariantManagementService $variants,
        ApiResponseFactory $responses,
    ): JsonResponse {
        try {
            $inventory = $variants->adjustInventory(strtolower($id), $input);
        } catch (CatalogManagementException $exception) {
            return $this->managementError($responses, $exception);
        }
        if ($inventory === null) {
            return $this->notFound($responses, 'Variant not found.');
        }

        return $this->privateResponse($responses->success($inventory));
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

    private function notFound(ApiResponseFactory $responses, string $message): JsonResponse
    {
        return $this->privateResponse($responses->failure([[
            'status' => '404',
            'code' => 'not_found',
            'message' => $message,
        ]], Response::HTTP_NOT_FOUND));
    }

    private function privateResponse(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }
}
