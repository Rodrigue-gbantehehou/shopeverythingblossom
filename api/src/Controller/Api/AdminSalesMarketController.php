<?php

namespace App\Controller\Api;

use App\Dto\SaveMarketPriceInput;
use App\Dto\SaveSalesMarketInput;
use App\Exception\CatalogManagementException;
use App\Service\ApiResponseFactory;
use App\Service\SalesMarketManagementService;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin/markets', name: 'api_v1_admin_markets_')]
final class AdminSalesMarketController
{
    #[Route('/options', name: 'options', methods: ['GET'])]
    #[IsGranted('permission.catalog.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(path: '/api/v1/admin/markets/options', operationId: 'getAdminMarketOptions', summary: 'List ICU country and currency options', tags: ['Administration'], security: [['Bearer' => []]], responses: [new OA\Response(response: 200, description: 'Localized country and currency options')])]
    public function options(Request $request, SalesMarketManagementService $markets, ApiResponseFactory $responses): JsonResponse
    {
        return $this->privateResponse($responses->success($markets->availableOptions((string) $request->attributes->get('_api_locale', 'en'))));
    }

    #[Route('', name: 'list', methods: ['GET'])]
    #[IsGranted('permission.catalog.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(path: '/api/v1/admin/markets', operationId: 'listAdminMarkets', summary: 'List configured country markets', tags: ['Administration'], security: [['Bearer' => []]], responses: [new OA\Response(response: 200, description: 'Markets')])]
    public function list(Request $request, SalesMarketManagementService $markets, ApiResponseFactory $responses): JsonResponse
    {
        return $this->privateResponse($responses->success($markets->list(false, (string) $request->attributes->get('_api_locale', 'en'))));
    }

    #[Route('', name: 'create', methods: ['POST'])]
    #[IsGranted('permission.catalog.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Post(path: '/api/v1/admin/markets', operationId: 'createAdminMarket', summary: 'Create a country market with its currency', tags: ['Administration'], security: [['Bearer' => []]], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/SaveSalesMarketInput')), responses: [new OA\Response(response: 201, description: 'Market created'), new OA\Response(response: 409, description: 'Country market already exists'), new OA\Response(response: 422, description: 'Invalid country or currency code')])]
    public function create(
        Request $request,
        #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] SaveSalesMarketInput $input,
        SalesMarketManagementService $markets,
        ApiResponseFactory $responses,
    ): JsonResponse {
        try {
            return $this->privateResponse($responses->success($markets->create($input, (string) $request->attributes->get('_api_locale', 'en')), [], Response::HTTP_CREATED));
        } catch (CatalogManagementException $exception) {
            return $this->managementError($responses, $exception);
        }
    }

    #[Route('/{marketId}', name: 'update', requirements: ['marketId' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['PUT'])]
    #[IsGranted('permission.catalog.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Put(path: '/api/v1/admin/markets/{marketId}', operationId: 'updateAdminMarket', summary: 'Update a market; prices must be removed before changing its country or currency', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'marketId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/SaveSalesMarketInput')), responses: [new OA\Response(response: 200, description: 'Market updated'), new OA\Response(response: 404, description: 'Market not found'), new OA\Response(response: 409, description: 'Market has prices or country already exists')])]
    public function update(
        string $marketId,
        Request $request,
        #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] SaveSalesMarketInput $input,
        SalesMarketManagementService $markets,
        ApiResponseFactory $responses,
    ): JsonResponse {
        try {
            $market = $markets->update(strtolower($marketId), $input, (string) $request->attributes->get('_api_locale', 'en'));
            return $market === null
                ? $this->managementError($responses, new CatalogManagementException('market_not_found', 'Market not found.', 404))
                : $this->privateResponse($responses->success($market));
        } catch (CatalogManagementException $exception) {
            return $this->managementError($responses, $exception);
        }
    }

    #[Route('/{marketId}/prices', name: 'prices', requirements: ['marketId' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['GET'])]
    #[IsGranted('permission.catalog.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(path: '/api/v1/admin/markets/{marketId}/prices', operationId: 'listAdminMarketPrices', summary: 'List configured variant prices for a market', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'marketId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))], responses: [new OA\Response(response: 200, description: 'Market prices'), new OA\Response(response: 404, description: 'Market not found')])]
    public function prices(string $marketId, SalesMarketManagementService $markets, ApiResponseFactory $responses): JsonResponse
    {
        $prices = $markets->listPrices(strtolower($marketId));
        return $prices === null
            ? $this->managementError($responses, new CatalogManagementException('market_not_found', 'Market not found.', 404))
            : $this->privateResponse($responses->success($prices));
    }

    #[Route('/{marketId}/variants/{variantId}/price', name: 'set_variant_price', requirements: ['marketId' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}', 'variantId' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['PUT'])]
    #[IsGranted('permission.catalog.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Put(path: '/api/v1/admin/markets/{marketId}/variants/{variantId}/price', operationId: 'setAdminMarketVariantPrice', summary: 'Create or replace a variant price for a market', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'marketId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')), new OA\Parameter(name: 'variantId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/SaveMarketPriceInput')), responses: [new OA\Response(response: 200, description: 'Market price saved'), new OA\Response(response: 404, description: 'Market or variant not found'), new OA\Response(response: 409, description: 'Market is inactive')])]
    public function setPrice(
        string $marketId,
        string $variantId,
        #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] SaveMarketPriceInput $input,
        SalesMarketManagementService $markets,
        ApiResponseFactory $responses,
    ): JsonResponse {
        try {
            $price = $markets->setVariantPrice(strtolower($marketId), strtolower($variantId), $input);
            return $price === null
                ? $this->managementError($responses, new CatalogManagementException('market_or_variant_not_found', 'Market or variant not found.', 404))
                : $this->privateResponse($responses->success($price));
        } catch (CatalogManagementException $exception) {
            return $this->managementError($responses, $exception);
        }
    }

    #[Route('/{marketId}/variants/{variantId}/price', name: 'remove_variant_price', requirements: ['marketId' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}', 'variantId' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['DELETE'])]
    #[IsGranted('permission.catalog.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Delete(path: '/api/v1/admin/markets/{marketId}/variants/{variantId}/price', operationId: 'removeAdminMarketVariantPrice', summary: 'Remove a market price from a variant', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'marketId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')), new OA\Parameter(name: 'variantId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))], responses: [new OA\Response(response: 200, description: 'Price removed'), new OA\Response(response: 404, description: 'Market not found')])]
    public function removePrice(string $marketId, string $variantId, SalesMarketManagementService $markets, ApiResponseFactory $responses): JsonResponse
    {
        if (!$markets->removeVariantPrice(strtolower($marketId), strtolower($variantId))) {
            return $this->managementError($responses, new CatalogManagementException('market_not_found', 'Market not found.', 404));
        }
        return $this->privateResponse($responses->success(['removed' => true]));
    }

    private function managementError(ApiResponseFactory $responses, CatalogManagementException $exception): JsonResponse
    {
        $error = ['status' => (string) $exception->httpStatus, 'code' => $exception->errorCode, 'message' => $exception->getMessage()];
        if ($exception->field !== null) {
            $error['field'] = $exception->field;
        }
        return $this->privateResponse($responses->failure([$error], $exception->httpStatus));
    }

    private function privateResponse(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }
}
