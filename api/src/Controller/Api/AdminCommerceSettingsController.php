<?php

namespace App\Controller\Api;

use App\Service\ApiResponseFactory;
use App\Service\CommerceSettingsService;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin/commerce-settings', name: 'api_v1_admin_commerce_settings_')]
final class AdminCommerceSettingsController
{
    #[Route('', name: 'get', methods: ['GET'])]
    #[IsGranted('permission.commerce_settings.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(path: '/api/v1/admin/commerce-settings', operationId: 'getAdminCommerceSettings', summary: 'Read owner-managed checkout, shipping, policies and payment provider settings', tags: ['Administration'], security: [['Bearer' => []]], responses: [new OA\Response(response: 200, description: 'Settings; provider credentials are represented by configuration flags only')])]
    public function get(Request $request, CommerceSettingsService $settings, ApiResponseFactory $responses): JsonResponse
    {
        return $this->private($responses->success($settings->adminSettings((string) $request->attributes->get('_api_locale', 'en'))));
    }

    #[Route('', name: 'save', methods: ['PUT'])]
    #[IsGranted('permission.commerce_settings.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Put(path: '/api/v1/admin/commerce-settings', operationId: 'saveAdminCommerceSettings', summary: 'Save owner-managed checkout, delivery, policy and write-only payment credentials', tags: ['Administration'], security: [['Bearer' => []]], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(type: 'object')), responses: [new OA\Response(response: 200, description: 'Saved settings without secret values'), new OA\Response(response: 422, description: 'Invalid configuration'), new OA\Response(response: 503, description: 'Credential encryption is not configured')])]
    public function save(Request $request, CommerceSettingsService $settings, ApiResponseFactory $responses): JsonResponse
    {
        try {
            $input = $request->toArray();
            $settings->saveAdminSettings($input);
            return $this->private($responses->success($settings->adminSettings((string) $request->attributes->get('_api_locale', 'en'))));
        } catch (\InvalidArgumentException $exception) {
            return $this->private($responses->failure([['status' => '422', 'code' => 'invalid_commerce_settings', 'message' => $exception->getMessage()]], Response::HTTP_UNPROCESSABLE_ENTITY));
        } catch (\JsonException $exception) {
            return $this->private($responses->failure([['status' => '400', 'code' => 'invalid_json', 'message' => 'Request body must be valid JSON.']], Response::HTTP_BAD_REQUEST));
        } catch (\RuntimeException $exception) {
            return $this->private($responses->failure([['status' => '503', 'code' => 'commerce_settings_encryption_unavailable', 'message' => 'Secure merchant credential storage is unavailable.']], Response::HTTP_SERVICE_UNAVAILABLE));
        }
    }

    private function private(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }
}
