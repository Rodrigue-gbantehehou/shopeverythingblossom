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
use App\Service\FeexPayPaymentService;
use App\Service\NigeriaBankDirectory;
use App\Service\PaymentOrderService;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\RateLimiter\RateLimiterFactory;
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

    #[Route('/api/v1/checkout/nigeria-banks', name: 'api_v1_checkout_nigeria_banks', methods: ['GET'])]
    #[OA\Get(path: '/api/v1/checkout/nigeria-banks', operationId: 'getCheckoutNigeriaBanks', summary: 'List the Nigerian banks accepted by "Pay with Bank"', tags: ['Checkout'], responses: [new OA\Response(response: 200, description: 'Bank codes and names'), new OA\Response(response: 409, description: 'Payments from Nigeria are not offered'), new OA\Response(response: 503, description: 'The bank list cannot be read')])]
    public function nigeriaBanks(CommerceSettingsService $settings, NigeriaBankDirectory $banks, ApiResponseFactory $responses): JsonResponse
    {
        if (!$settings->isOfferedAtCheckout('feexpay') || !in_array(\App\Payment\FeexPayProviderDefinition::PAY_WITH_BANK, $settings->feexPayChannels(), true)) {
            return $responses->failure([['status' => '409', 'code' => 'payment_method_unavailable', 'message' => 'This payment method is not available.']], Response::HTTP_CONFLICT);
        }
        $list = $banks->all();
        $response = $list === []
            ? $responses->failure([['status' => '503', 'code' => 'bank_list_unavailable', 'message' => 'The bank list is not available right now.']], Response::HTTP_SERVICE_UNAVAILABLE)
            : $responses->success($list);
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
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire(service: 'limiter.mobile_money_payment_ip')] RateLimiterFactory $mobileMoneyLimiter,
    ): JsonResponse {
        $cart = $carts->findCurrent($this->currentUser($tokens), $carts->guestTokenFrom($request));
        if ($cart === null) return $responses->failure([['status' => '404', 'code' => 'cart_not_found', 'message' => 'The cart was not found.']], Response::HTTP_NOT_FOUND);

        $idempotencyKey = $request->headers->get('Idempotency-Key', '');
        if (!is_string($idempotencyKey) || !preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey)) {
            return $responses->failure([['status' => '422', 'code' => 'idempotency_key_required', 'message' => 'Provide a valid Idempotency-Key header.']], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Each request can ring a phone, so a single address cannot send them without limit.
        if ($input->provider === 'feexpay') {
            $limit = $mobileMoneyLimiter->create($request->getClientIp() ?? 'unknown')->consume(1);
            if (!$limit->isAccepted()) {
                $response = $responses->failure([['status' => '429', 'code' => 'rate_limit_exceeded', 'message' => 'Too many payment attempts. Please try again later.']], Response::HTTP_TOO_MANY_REQUESTS);
                $response->headers->set('Retry-After', (string) max(1, $limit->getRetryAfter()->getTimestamp() - time()));
                return $response;
            }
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
    public function paymentStatus(string $orderId, string $paymentId, Request $request, \Doctrine\ORM\EntityManagerInterface $entityManager, FeexPayPaymentService $feexPay, ApiResponseFactory $responses): JsonResponse
    {
        $payment = $this->authorizedPayment($orderId, $paymentId, $request, $entityManager);
        if ($payment === null) return $this->paymentNotFound($responses);
        if ($payment->getProvider() === 'feexpay' && in_array($payment->getStatus(), ['pending', 'expired'], true)) {
            $payment = $feexPay->refresh($payment->getId()) ?? $payment;
        }

        return $this->paymentState($payment, $responses);
    }

    #[Route('/api/v1/checkout/payment-status/{orderId}/{paymentId}/abandon', name: 'api_v1_checkout_payment_abandon', requirements: ['orderId' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}', 'paymentId' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['POST'])]
    #[OA\Post(path: '/api/v1/checkout/payment-status/{orderId}/{paymentId}/abandon', operationId: 'abandonCheckoutPayment', summary: 'Read FeexPay again, then let the customer retry if the attempt is still pending', tags: ['Checkout'], parameters: [new OA\Parameter(name: 'orderId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')), new OA\Parameter(name: 'paymentId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')), new OA\Parameter(name: 'X-Order-Access-Token', in: 'header', required: true, schema: new OA\Schema(type: 'string'))], responses: [new OA\Response(response: 200, description: 'Resulting payment state. Pending with failureCode "abandoned" means that a new attempt is allowed; pending alone means that FeexPay could not be read'), new OA\Response(response: 404, description: 'Unknown attempt or invalid token')])]
    public function abandonPayment(string $orderId, string $paymentId, Request $request, \Doctrine\ORM\EntityManagerInterface $entityManager, FeexPayPaymentService $feexPay, ApiResponseFactory $responses): JsonResponse
    {
        $payment = $this->authorizedPayment($orderId, $paymentId, $request, $entityManager);
        if ($payment === null || $payment->getProvider() !== 'feexpay') return $this->paymentNotFound($responses);

        return $this->paymentState($feexPay->abandon($payment->getId()) ?? $payment, $responses);
    }

    private function authorizedPayment(string $orderId, string $paymentId, Request $request, \Doctrine\ORM\EntityManagerInterface $entityManager): ?Payment
    {
        $orderId = strtolower($orderId);
        $paymentId = strtolower($paymentId);
        $payment = $entityManager->getRepository(Payment::class)->findOneBy(['id' => $paymentId]);
        $token = $request->headers->get('X-Order-Access-Token');
        $expected = rtrim(strtr(base64_encode(hash_hmac('sha256', $orderId.':'.$paymentId, $this->statusTokenSecret, true)), '+/', '-_'), '=');

        return $payment instanceof Payment && $payment->getOrder() instanceof CustomerOrder && $payment->getOrder()->getId() === $orderId
            && is_string($token) && hash_equals($expected, $token) ? $payment : null;
    }

    private function paymentNotFound(ApiResponseFactory $responses): JsonResponse
    {
        return $responses->failure([['status' => '404', 'code' => 'payment_status_not_found', 'message' => 'The payment status could not be found.']], Response::HTTP_NOT_FOUND);
    }

    private function paymentState(Payment $payment, ApiResponseFactory $responses): JsonResponse
    {
        // Another attempt of this order may have been confirmed meanwhile: nothing is left to approve.
        $status = $payment->getStatus() !== 'paid' && in_array($payment->getOrder()->getStatus(), ['processing', 'paid_stock_review'], true) ? 'paid' : $payment->getStatus();
        $pending = $status === 'pending' && $payment->getOrder()->getStatus() === 'pending';
        $bank = $payment->getBankDetails();
        $response = $responses->success(['orderNumber' => $payment->getOrder()->getOrderNumber(), 'orderStatus' => $payment->getOrder()->getStatus(), 'paymentStatus' => $status, 'failureCode' => $payment->getFailureCode(), 'flow' => \App\Payment\FeexPayCatalog::network($payment->getChannel())['flow'] ?? null, 'redirectUrl' => $pending ? $payment->getRedirectUrl() : null, 'bankTransfer' => $pending && isset($bank['accountNumber']) ? [
            'bankName' => $bank['bankName'], 'accountNumber' => $bank['accountNumber'], 'accountName' => $bank['accountName'],
            'amountMinor' => $payment->getChargedMinor(), 'currency' => $payment->getCurrency(), 'deadline' => $bank['deadline'],
        ] : null]);
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }

    private function currentUser(TokenStorageInterface $tokens): ?User
    {
        $user = $tokens->getToken()?->getUser();
        return $user instanceof User ? $user : null;
    }
}
