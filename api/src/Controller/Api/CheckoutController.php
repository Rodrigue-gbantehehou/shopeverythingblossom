<?php

namespace App\Controller\Api;

use App\Dto\CreatePaymentIntentInput;
use App\Entity\User;
use App\Entity\Payment;
use App\Entity\CustomerOrder;
use App\Exception\PaymentCheckoutException;
use App\Service\ApiResponseFactory;
use App\Service\CartService;
use App\Service\CommerceSettingsService;
use App\Service\PaymentOrderService;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/** Checkout availability and server-owned order/payment initiation. */
final class CheckoutController
{
    public function __construct(#[\Symfony\Component\DependencyInjection\Attribute\Autowire('%env(APP_SECRET)%')] private readonly string $statusTokenSecret)
    {
    }

    #[Route('/api/v1/checkout/availability', name: 'api_v1_checkout_availability', methods: ['GET'])]
    #[OA\Get(path: '/api/v1/checkout/availability', operationId: 'getCheckoutAvailability', summary: 'Read whether checkout is currently available', tags: ['Checkout'], responses: [new OA\Response(response: 200, description: 'Checkout gate and unresolved configuration requirements')])]
    public function availability(CommerceSettingsService $settings, ApiResponseFactory $responses): JsonResponse
    {
        $commerce = $settings->publicCheckoutSettings();
        $response = $responses->success([
            'available' => $commerce['blockers'] === [],
            'shipping' => ['configured' => count($commerce['shipping']['methods']) > 0, 'pricing' => 'configured_methods_or_manual', 'methods' => $commerce['shipping']['methods']],
            'payment' => ['configured' => count($commerce['paymentMethods']) > 0, 'methods' => $commerce['paymentMethods']],
            'blockers' => $commerce['blockers'],
        ]);
        $response->headers->set('Cache-Control', 'no-store');
        return $response;
    }

    #[Route('/api/v1/checkout/payment-intent', name: 'api_v1_checkout_payment_intent', methods: ['POST'])]
    #[OA\Post(
        path: '/api/v1/checkout/payment-intent', operationId: 'createCheckoutPaymentIntent',
        summary: 'Reprice the cart, create an order and prepare a verified payment with an enabled provider', tags: ['Checkout'],
        security: [['Bearer' => []], ['GuestCartCookie' => []]],
        parameters: [new OA\Parameter(name: 'Idempotency-Key', in: 'header', required: true, schema: new OA\Schema(type: 'string', minLength: 16, maxLength: 100)), new OA\Parameter(name: 'lang', in: 'query', schema: new OA\Schema(type: 'string', enum: ['en', 'fr']))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/CreatePaymentIntentInput')),
        responses: [new OA\Response(response: 200, description: 'Order and safe payment redirect or widget data'), new OA\Response(response: 409, description: 'Checkout, price, stock, shipping or provider is unavailable'), new OA\Response(response: 422, description: 'Invalid checkout details')],
    )]
    public function createPaymentIntent(
        Request $request,
        #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] CreatePaymentIntentInput $input,
        CartService $carts,
        PaymentOrderService $orders,
        TokenStorageInterface $tokens,
        ApiResponseFactory $responses,
    ): JsonResponse {
        $guestToken = $request->cookies->get('cart_token');
        $cart = $carts->findCurrent($this->currentUser($tokens), is_string($guestToken) ? $guestToken : null);
        if ($cart === null) return $responses->failure([['status' => '404', 'code' => 'cart_not_found', 'message' => 'The cart was not found.']], Response::HTTP_NOT_FOUND);

        $idempotencyKey = $request->headers->get('Idempotency-Key', '');
        if (!is_string($idempotencyKey) || !preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey)) {
            return $responses->failure([['status' => '422', 'code' => 'idempotency_key_required', 'message' => 'Provide a valid Idempotency-Key header.']], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $result = $orders->start($cart, $input, $this->currentUser($tokens), (string) $request->attributes->get('_api_locale', 'en'), $idempotencyKey);
            $response = $responses->success($result);
            $response->headers->set('Cache-Control', 'private, no-store');
            return $response;
        } catch (PaymentCheckoutException $exception) {
            return $responses->failure([['status' => (string) $exception->httpStatus, 'code' => $exception->errorCode, 'message' => $exception->getMessage()]], $exception->httpStatus);
        } catch (UniqueConstraintViolationException) {
            return $responses->failure([['status' => '409', 'code' => 'idempotency_key_conflict', 'message' => 'This checkout request has already been processed.']], Response::HTTP_CONFLICT);
        }
    }

    #[Route('/api/v1/checkout/payment-status/{orderId}/{paymentId}', name: 'api_v1_checkout_payment_status', requirements: ['orderId' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}', 'paymentId' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['GET'])]
    #[OA\Get(path: '/api/v1/checkout/payment-status/{orderId}/{paymentId}', operationId: 'getCheckoutPaymentStatus', summary: 'Read a minimal payment state using the short-lived checkout access token', tags: ['Checkout'], parameters: [new OA\Parameter(name: 'orderId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')), new OA\Parameter(name: 'paymentId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')), new OA\Parameter(name: 'X-Order-Access-Token', in: 'header', required: true, schema: new OA\Schema(type: 'string'))], responses: [new OA\Response(response: 200, description: 'Minimal verified payment status'), new OA\Response(response: 404, description: 'Order or payment was not found')])]
    public function paymentStatus(string $orderId, string $paymentId, Request $request, \Doctrine\ORM\EntityManagerInterface $entityManager, ApiResponseFactory $responses): JsonResponse
    {
        $orderId = strtolower($orderId);
        $paymentId = strtolower($paymentId);
        $payment = $entityManager->getRepository(Payment::class)->findOneBy(['id' => $paymentId]);
        $token = $request->headers->get('X-Order-Access-Token');
        $expected = rtrim(strtr(base64_encode(hash_hmac('sha256', $orderId.':'.$paymentId, $this->statusTokenSecret, true)), '+/', '-_'), '=');
        if (!$payment instanceof Payment || !$payment->getOrder() instanceof CustomerOrder || $payment->getOrder()->getId() !== $orderId
            || !is_string($token) || !hash_equals($expected, $token)) {
            return $responses->failure([['status' => '404', 'code' => 'payment_status_not_found', 'message' => 'The payment status could not be found.']], Response::HTTP_NOT_FOUND);
        }
        $response = $responses->success(['orderNumber' => $payment->getOrder()->getOrderNumber(), 'orderStatus' => $payment->getOrder()->getStatus(), 'paymentStatus' => $payment->getStatus()]);
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }

    private function currentUser(TokenStorageInterface $tokens): ?User
    {
        $user = $tokens->getToken()?->getUser();
        return $user instanceof User ? $user : null;
    }
}
