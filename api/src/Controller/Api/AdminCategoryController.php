<?php

namespace App\Controller\Api;

use App\Dto\CreateCategoryInput;
use App\Dto\UpdateCategoryInput;
use App\Exception\CatalogManagementException;
use App\Service\ApiResponseFactory;
use App\Service\CategoryManagementService;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin/categories', name: 'api_v1_admin_categories_')]
final class AdminCategoryController
{
    private const MAX_PAGE_SIZE = 100;

    #[Route('', name: 'list', methods: ['GET'])]
    #[IsGranted('permission.catalog.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(
        path: '/api/v1/admin/categories',
        operationId: 'listAdminCategories',
        summary: 'List all categories, including inactive categories',
        tags: ['Administration'],
        security: [['Bearer' => []]],
        parameters: [
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)),
            new OA\Parameter(name: 'size', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 50)),
        ],
        responses: [new OA\Response(response: 200, description: 'Category collection and pagination')],
    )]
    public function list(Request $request, CategoryManagementService $categories, ApiResponseFactory $responses): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $size = min(self::MAX_PAGE_SIZE, max(1, $request->query->getInt('size', 50)));
        $result = $categories->list($page, $size);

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
        path: '/api/v1/admin/categories',
        operationId: 'createAdminCategory',
        summary: 'Create a category and its English/French translations',
        tags: ['Administration'],
        security: [['Bearer' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/CreateCategoryInput')),
        responses: [new OA\Response(response: 201, description: 'Category created'), new OA\Response(response: 409, description: 'Slug already exists'), new OA\Response(response: 422, description: 'Invalid category or parent reference')],
    )]
    public function create(
        #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] CreateCategoryInput $input,
        CategoryManagementService $categories,
        ApiResponseFactory $responses,
    ): JsonResponse {
        try {
            $category = $categories->create($input);
            return $this->privateResponse($responses->success($category, [], Response::HTTP_CREATED));
        } catch (CatalogManagementException $exception) {
            return $this->managementError($responses, $exception);
        }
    }

    #[Route('/{id}', name: 'show', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['GET'])]
    #[IsGranted('permission.catalog.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(
        path: '/api/v1/admin/categories/{id}',
        operationId: 'getAdminCategory',
        summary: 'Get a category and all its translations',
        tags: ['Administration'],
        security: [['Bearer' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        responses: [new OA\Response(response: 200, description: 'Category details'), new OA\Response(response: 404, description: 'Category not found')],
    )]
    public function show(string $id, CategoryManagementService $categories, ApiResponseFactory $responses): JsonResponse
    {
        $category = $categories->get(strtolower($id));
        if ($category === null) {
            return $this->notFound($responses);
        }

        return $this->privateResponse($responses->success($category));
    }

    #[Route('/{id}', name: 'update', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['PUT'])]
    #[IsGranted('permission.catalog.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Put(
        path: '/api/v1/admin/categories/{id}',
        operationId: 'updateAdminCategory',
        summary: 'Replace category fields and its translations',
        tags: ['Administration'],
        security: [['Bearer' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/UpdateCategoryInput')),
        responses: [new OA\Response(response: 200, description: 'Category updated'), new OA\Response(response: 404, description: 'Category not found'), new OA\Response(response: 409, description: 'Slug already exists'), new OA\Response(response: 422, description: 'Invalid category or parent reference')],
    )]
    public function update(
        string $id,
        #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] UpdateCategoryInput $input,
        CategoryManagementService $categories,
        ApiResponseFactory $responses,
    ): JsonResponse {
        try {
            $category = $categories->update(strtolower($id), $input);
        } catch (CatalogManagementException $exception) {
            return $this->managementError($responses, $exception);
        }
        if ($category === null) {
            return $this->notFound($responses);
        }

        return $this->privateResponse($responses->success($category));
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
            'message' => 'Category not found.',
        ]], Response::HTTP_NOT_FOUND));
    }

    private function privateResponse(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }
}
