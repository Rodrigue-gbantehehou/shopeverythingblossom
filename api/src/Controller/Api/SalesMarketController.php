<?php

namespace App\Controller\Api;

use App\Service\ApiResponseFactory;
use App\Service\SalesMarketManagementService;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class SalesMarketController
{
    #[Route('/api/v1/markets', name: 'api_v1_sales_markets', methods: ['GET'])]
    #[OA\Get(
        path: '/api/v1/markets',
        operationId: 'listSalesMarkets',
        summary: 'List active country and currency markets',
        tags: ['Markets'],
        responses: [new OA\Response(response: 200, description: 'Enabled sales markets')],
    )]
    public function list(Request $request, SalesMarketManagementService $markets, ApiResponseFactory $responses): JsonResponse
    {
        return $responses->success($markets->list(true, (string) $request->attributes->get('_api_locale', 'en')));
    }
}
