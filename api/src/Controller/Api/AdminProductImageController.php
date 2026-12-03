<?php

namespace App\Controller\Api;

use App\Service\ApiResponseFactory;
use App\Service\ProductImageManagementService;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin', name: 'api_v1_admin_product_images_')]
final class AdminProductImageController
{
    #[Route('/products/{productId}/images', requirements: ['productId' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['GET'])]
    #[IsGranted('permission.catalog.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(path: '/api/v1/admin/products/{productId}/images', operationId: 'listAdminProductImages', summary: 'List images assigned to a product', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'productId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))], responses: [new OA\Response(response: 200, description: 'Product images'), new OA\Response(response: 404, description: 'Product not found')])]
    public function list(string $productId, ProductImageManagementService $images, ApiResponseFactory $responses): JsonResponse
    {
        $result = $images->list(strtolower($productId));
        if ($result === null) {
            return $this->error($responses, Response::HTTP_NOT_FOUND, 'not_found', 'Product not found.');
        }

        return $this->private($responses->success($result));
    }

    #[Route('/products/{productId}/images', requirements: ['productId' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['POST'])]
    #[IsGranted('permission.catalog.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Post(
        path: '/api/v1/admin/products/{productId}/images',
        operationId: 'createAdminProductImage',
        summary: 'Assign an uploaded local media file to a product',
        tags: ['Administration'],
        security: [['Bearer' => []]],
        parameters: [new OA\Parameter(name: 'productId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            type: 'object',
            required: ['path', 'position', 'cover', 'translations'],
            properties: [
                new OA\Property(property: 'path', type: 'string', pattern: '^/media/[a-f0-9]{32}\\.(jpg|png|webp)$'),
                new OA\Property(property: 'position', type: 'integer', minimum: 0),
                new OA\Property(property: 'cover', type: 'boolean'),
                new OA\Property(property: 'sourceAttribution', type: 'string', nullable: true),
                new OA\Property(property: 'sourceUrl', type: 'string', nullable: true),
                new OA\Property(property: 'license', type: 'string', nullable: true),
                new OA\Property(property: 'licenseUrl', type: 'string', nullable: true),
                new OA\Property(property: 'translations', type: 'object'),
            ],
        )),
        responses: [new OA\Response(response: 201, description: 'Product image assigned'), new OA\Response(response: 404, description: 'Product not found'), new OA\Response(response: 422, description: 'Invalid media reference, attribution or alt text')],
    )]
    public function create(string $productId, Request $request, ProductImageManagementService $images, ApiResponseFactory $responses): JsonResponse
    {
        try {
            $payload = $request->toArray();
        } catch (\Throwable) {
            $payload = [];
        }
        try {
            $result = $images->create(strtolower($productId), $payload);
        } catch (\InvalidArgumentException) {
            return $this->error($responses, Response::HTTP_UNPROCESSABLE_ENTITY, 'invalid_product_image', 'The image payload or local media reference is invalid.');
        }
        if ($result === null) {
            return $this->error($responses, Response::HTTP_NOT_FOUND, 'not_found', 'Product not found.');
        }

        return $this->private($responses->success($result, [], Response::HTTP_CREATED));
    }

    #[Route('/product-images/{id}', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['PUT'])]
    #[IsGranted('permission.catalog.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Put(path: '/api/v1/admin/product-images/{id}', operationId: 'updateAdminProductImage', summary: 'Replace product image metadata and translations', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(type: 'object')), responses: [new OA\Response(response: 200, description: 'Product image updated'), new OA\Response(response: 404, description: 'Product image not found'), new OA\Response(response: 422, description: 'Invalid local media reference or image metadata')])]
    public function update(string $id, Request $request, ProductImageManagementService $images, ApiResponseFactory $responses): JsonResponse
    {
        try {
            $payload = $request->toArray();
        } catch (\Throwable) {
            $payload = [];
        }
        try {
            $result = $images->update(strtolower($id), $payload);
        } catch (\InvalidArgumentException) {
            return $this->error($responses, Response::HTTP_UNPROCESSABLE_ENTITY, 'invalid_product_image', 'The image payload or local media reference is invalid.');
        }
        if ($result === null) {
            return $this->error($responses, Response::HTTP_NOT_FOUND, 'not_found', 'Product image not found.');
        }

        return $this->private($responses->success($result));
    }

    #[Route('/product-images/{id}', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['DELETE'])]
    #[IsGranted('permission.catalog.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Delete(path: '/api/v1/admin/product-images/{id}', operationId: 'deleteAdminProductImage', summary: 'Remove an image from a product without deleting its media file', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))], responses: [new OA\Response(response: 204, description: 'Product image association removed'), new OA\Response(response: 404, description: 'Product image not found')])]
    public function delete(string $id, ProductImageManagementService $images, ApiResponseFactory $responses): JsonResponse
    {
        if (!$images->delete(strtolower($id))) {
            return $this->error($responses, Response::HTTP_NOT_FOUND, 'not_found', 'Product image not found.');
        }

        return $this->private(new JsonResponse(null, Response::HTTP_NO_CONTENT));
    }

    private function error(ApiResponseFactory $responses, int $status, string $code, string $message): JsonResponse
    {
        return $this->private($responses->failure([['status' => (string) $status, 'code' => $code, 'message' => $message]], $status));
    }

    private function private(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }
}
