<?php

namespace App\Controller\Api;

use App\Activity\ActivityRecorder;
use App\Service\ApiResponseFactory;
use App\Service\OrderAlertSettingsService;
use App\Service\OrderNotificationSender;
use OpenApi\Attributes as OA;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Exception\JsonException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin/order-alerts', name: 'api_v1_admin_order_alerts_')]
final class AdminOrderAlertController
{
    #[Route('', name: 'get', methods: ['GET'])]
    #[IsGranted('permission.commerce_settings.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(path: '/api/v1/admin/order-alerts', operationId: 'getAdminOrderAlerts', summary: 'Read who is e-mailed when an order is paid', tags: ['Administration'], security: [['Bearer' => []]], responses: [new OA\Response(response: 200, description: 'Alert settings')])]
    public function get(OrderAlertSettingsService $settings, ApiResponseFactory $responses): JsonResponse
    {
        return $this->private($responses->success($settings->get()));
    }

    #[Route('', name: 'save', methods: ['PUT'])]
    #[IsGranted('permission.commerce_settings.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Put(path: '/api/v1/admin/order-alerts', operationId: 'saveAdminOrderAlerts', summary: 'Save who is e-mailed when an order is paid', tags: ['Administration'], security: [['Bearer' => []]], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(type: 'object')), responses: [new OA\Response(response: 200, description: 'Alert settings saved'), new OA\Response(response: 422, description: 'Invalid settings')])]
    public function save(Request $request, OrderAlertSettingsService $settings, ApiResponseFactory $responses): JsonResponse
    {
        try {
            $settings->save($request->toArray());
        } catch (\InvalidArgumentException|JsonException $exception) {
            return $this->private($responses->failure([['status' => '422', 'code' => 'invalid_order_alerts', 'message' => $exception instanceof JsonException ? 'Request body must be valid JSON.' : $exception->getMessage()]], Response::HTTP_UNPROCESSABLE_ENTITY));
        }

        return $this->private($responses->success($settings->get()));
    }

    #[Route('/test', name: 'test', methods: ['POST'])]
    #[IsGranted('permission.commerce_settings.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Post(path: '/api/v1/admin/order-alerts/test', operationId: 'testAdminOrderAlerts', summary: 'Send a test e-mail to the saved recipients', tags: ['Administration'], security: [['Bearer' => []]], responses: [new OA\Response(response: 200, description: 'Accepted by the mail server'), new OA\Response(response: 422, description: 'No recipient saved'), new OA\Response(response: 502, description: 'The mail server refused the e-mail')])]
    public function test(OrderNotificationSender $sender, ActivityRecorder $activity, LoggerInterface $logger, ApiResponseFactory $responses): JsonResponse
    {
        try {
            $sender->sendTest();
        } catch (\InvalidArgumentException $exception) {
            return $this->private($responses->failure([['status' => '422', 'code' => 'order_alert_recipient_required', 'message' => $exception->getMessage()]], Response::HTTP_UNPROCESSABLE_ENTITY));
        } catch (\Throwable $exception) {
            $logger->error('Order alert test could not be sent: {reason}.', ['reason' => \App\Service\TransactionalEmailSender::reason($exception)]);

            return $this->private($responses->failure([['status' => '502', 'code' => 'order_alert_test_failed', 'message' => 'The mail server refused the test e-mail.']], Response::HTTP_BAD_GATEWAY));
        }

        // The e-mail has already left.
        $activity->tryRecord('settings', 'tested', 'setting', null, 'order.alerts');

        return $this->private($responses->success(['sent' => true]));
    }

    private function private(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
