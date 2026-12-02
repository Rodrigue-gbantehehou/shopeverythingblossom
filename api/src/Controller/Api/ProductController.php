<?php

namespace App\Controller\Api;

use App\Service\ApiResponseFactory;
use App\Service\ProductCatalogService;
use App\Service\SalesMarketManagementService;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/products', name: 'api_v1_products_')]
final class ProductController
{
    private const MAX_PAGE_SIZE = 100;

    #[Route('', name: 'list', methods: ['GET'])]
    #[OA\Get(
        path: '/api/v1/products',
        operationId: 'listProducts',
        summary: 'List active products',
        tags: ['Catalogue'],
        parameters: [
            new OA\Parameter(name: 'page', in: 'query', description: 'Page number (1-based)', schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)),
            new OA\Parameter(name: 'size', in: 'query', description: 'Page size (maximum 100)', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 24)),
            new OA\Parameter(name: 'lang', in: 'query', description: 'Content locale: en or fr; overrides Accept-Language', schema: new OA\Schema(type: 'string', enum: ['en', 'fr'])),
            new OA\Parameter(name: 'market', in: 'query', description: 'Active sales market UUID; without it, the API returns legacy base prices', schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [new OA\Response(response: 200, description: 'Products and pagination metadata')],
    )]
    public function list(Request $request, ProductCatalogService $catalog, SalesMarketManagementService $markets, ApiResponseFactory $responses): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $pageSize = min(self::MAX_PAGE_SIZE, max(1, $request->query->getInt('size', 24)));
        $locale = (string) $request->attributes->get('_api_locale', 'en');
        $market = $this->resolveMarket($request, $markets);
        $result = $catalog->list($page, $pageSize, $locale, $market);
        $totalPages = (int) ceil($result['total'] / $pageSize);

        return $responses->success($result['items'], [
            'pagination' => [
                'page' => $page,
                'size' => $pageSize,
                'totalItems' => $result['total'],
                'totalPages' => $totalPages,
            ],
        ]);
    }

    #[Route('/{id}', name: 'show', requirements: ['id' => '[0-9a-fA-F-]{36}'], methods: ['GET'])]
    #[OA\Get(
        path: '/api/v1/products/{id}',
        operationId: 'getProduct',
        summary: 'Get an active product by UUID',
        tags: ['Catalogue'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
            new OA\Parameter(name: 'lang', in: 'query', description: 'Content locale: en or fr; overrides Accept-Language', schema: new OA\Schema(type: 'string', enum: ['en', 'fr'])),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Product details'),
            new OA\Response(response: 404, description: 'Product not found'),
        ],
    )]
    public function show(string $id, Request $request, ProductCatalogService $catalog, SalesMarketManagementService $markets, ApiResponseFactory $responses): JsonResponse
    {
        if (!preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/i', $id)) {
            throw new NotFoundHttpException('Product not found.');
        }

        $product = $catalog->get(strtolower($id), (string) $request->attributes->get('_api_locale', 'en'), $this->resolveMarket($request, $markets));
        if ($product === null) {
            throw new NotFoundHttpException('Product not found.');
        }

        return $responses->success($product);
    }

    private function resolveMarket(Request $request, SalesMarketManagementService $markets): ?\App\Entity\SalesMarket
    {
        $id = $request->query->get('market');
        if (!is_string($id) || $id === '') return null;
        $market = $markets->getActive(strtolower($id));
        if ($market === null) throw new NotFoundHttpException('Sales market not found.');
        return $market;
    }
}
