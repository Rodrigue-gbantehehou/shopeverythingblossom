<?php

namespace App\Controller\Api;

use App\Dto\SaveCouponInput;
use App\Exception\CouponManagementException;
use App\Service\ApiResponseFactory;
use App\Service\CouponManagementService;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin/coupons', name: 'api_v1_admin_coupons_')]
final class AdminCouponController
{
    #[Route('', name: 'list', methods: ['GET'])]
    #[IsGranted('permission.coupons.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(path: '/api/v1/admin/coupons', operationId: 'listAdminCoupons', summary: 'List coupons for administration', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)), new OA\Parameter(name: 'size', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 50))], responses: [new OA\Response(response: 200, description: 'Coupon collection and pagination')])]
    public function list(Request $request, CouponManagementService $coupons, ApiResponseFactory $responses): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $size = min(100, max(1, $request->query->getInt('size', 50)));
        $result = $coupons->list($page, $size);
        return $this->privateResponse($responses->success($result['items'], ['pagination' => ['page' => $page, 'size' => $size, 'totalItems' => $result['total'], 'totalPages' => (int) ceil($result['total'] / $size)]]));
    }

    #[Route('', name: 'create', methods: ['POST'])]
    #[IsGranted('permission.coupons.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Post(path: '/api/v1/admin/coupons', operationId: 'createAdminCoupon', summary: 'Create a coupon', tags: ['Administration'], security: [['Bearer' => []]], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/SaveCouponInput')), responses: [new OA\Response(response: 201, description: 'Coupon created'), new OA\Response(response: 409, description: 'Coupon code already exists'), new OA\Response(response: 422, description: 'Invalid coupon')])]
    public function create(#[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] SaveCouponInput $input, CouponManagementService $coupons, ApiResponseFactory $responses): JsonResponse
    {
        try { return $this->privateResponse($responses->success($coupons->create($input), [], Response::HTTP_CREATED)); }
        catch (CouponManagementException $exception) { return $this->managementError($responses, $exception); }
    }

    #[Route('/{id}', name: 'show', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['GET'])]
    #[IsGranted('permission.coupons.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(path: '/api/v1/admin/coupons/{id}', operationId: 'getAdminCoupon', summary: 'Get a coupon', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))], responses: [new OA\Response(response: 200, description: 'Coupon'), new OA\Response(response: 404, description: 'Coupon not found')])]
    public function show(string $id, CouponManagementService $coupons, ApiResponseFactory $responses): JsonResponse
    {
        $coupon = $coupons->get(strtolower($id));
        return $this->privateResponse($coupon === null ? $this->notFound($responses) : $responses->success($coupon));
    }

    #[Route('/{id}', name: 'update', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['PUT'])]
    #[IsGranted('permission.coupons.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Put(path: '/api/v1/admin/coupons/{id}', operationId: 'updateAdminCoupon', summary: 'Replace coupon rules and translations', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/SaveCouponInput')), responses: [new OA\Response(response: 200, description: 'Coupon updated'), new OA\Response(response: 404, description: 'Coupon not found'), new OA\Response(response: 409, description: 'Coupon code already exists'), new OA\Response(response: 422, description: 'Invalid coupon')])]
    public function update(string $id, #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] SaveCouponInput $input, CouponManagementService $coupons, ApiResponseFactory $responses): JsonResponse
    {
        try {
            $coupon = $coupons->update(strtolower($id), $input);
            return $this->privateResponse($coupon === null ? $this->notFound($responses) : $responses->success($coupon));
        } catch (CouponManagementException $exception) { return $this->managementError($responses, $exception); }
    }

    private function managementError(ApiResponseFactory $responses, CouponManagementException $exception): JsonResponse
    {
        $error = ['status' => (string) $exception->httpStatus, 'code' => $exception->errorCode, 'message' => $exception->getMessage()];
        if ($exception->field !== null) $error['field'] = $exception->field;
        return $this->privateResponse($responses->failure([$error], $exception->httpStatus));
    }

    private function notFound(ApiResponseFactory $responses): JsonResponse
    {
        return $responses->failure([['status' => '404', 'code' => 'not_found', 'message' => 'Coupon not found.']], Response::HTTP_NOT_FOUND);
    }

    private function privateResponse(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }
}
