<?php

namespace App\Controller\Api;

use App\Service\ApiResponseFactory;
use App\Service\CategoryCatalogService;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/categories', name: 'api_v1_categories_')]
final class CategoryController
{
    private const MAX_PAGE_SIZE = 100;

    #[Route('', name: 'list', methods: ['GET'])]
    #[OA\Get(
        path: '/api/v1/categories',
        operationId: 'listCategories',
        summary: 'List active product categories',
        tags: ['Catalogue'],
        parameters: [
            new OA\Parameter(name: 'page', in: 'query', description: 'Page number (1-based)', schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)),
            new OA\Parameter(name: 'size', in: 'query', description: 'Page size (maximum 100)', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 50)),
            new OA\Parameter(name: 'lang', in: 'query', description: 'Content locale: en or fr; overrides Accept-Language', schema: new OA\Schema(type: 'string', enum: ['en', 'fr'])),
        ],
        responses: [new OA\Response(response: 200, description: 'Active categories with localized content, an optional imagePath media reference, and pagination metadata')],
    )]
    public function list(Request $request, CategoryCatalogService $catalog, ApiResponseFactory $responses): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $pageSize = min(self::MAX_PAGE_SIZE, max(1, $request->query->getInt('size', 50)));
        $locale = (string) $request->attributes->get('_api_locale', 'en');
        $result = $catalog->list($page, $pageSize, $locale);

        return $responses->success($result['items'], [
            'pagination' => [
                'page' => $page,
                'size' => $pageSize,
                'totalItems' => $result['total'],
                'totalPages' => (int) ceil($result['total'] / $pageSize),
            ],
        ]);
    }
}
