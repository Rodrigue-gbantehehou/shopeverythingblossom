<?php

namespace App\Controller\Api;

use App\Dto\RetryOrderPaymentInput;
use App\Entity\CustomerOrder;
use App\Entity\OrderItem;
use App\Entity\Payment;
use App\Entity\Shipment;
use App\Entity\User;
use App\Exception\PaymentCheckoutException;
use App\Service\ApiResponseFactory;
use App\Service\CustomerOrderHistory;
use App\Service\PaymentOrderService;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/account/orders', name: 'api_v1_account_orders_')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class AccountOrderController
{
    #[Route('', name: 'list', methods: ['GET'])]
    #[OA\Get(
        path: '/api/v1/account/orders',
        operationId: 'listAccountOrders',
        summary: 'List the authenticated customer orders. An unpaid order is listed once, for 24 hours',
        tags: ['Account'],
        security: [['Bearer' => []]],
        parameters: [
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)),
            new OA\Parameter(name: 'size', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 20)),
        ],
        responses: [new OA\Response(response: 200, description: 'Paginated orders owned by the authenticated customer'), new OA\Response(response: 401, description: 'Authentication required')],
    )]
    public function list(Request $request, CustomerOrderHistory $history, EntityManagerInterface $em, TokenStorageInterface $tokens, ApiResponseFactory $responses): JsonResponse
    {
        $user = $this->currentUser($tokens);
        if (!$user instanceof User) {
            return $this->private($responses->failure([['status' => '401', 'code' => 'authentication_required', 'message' => 'Authentication is required.']], Response::HTTP_UNAUTHORIZED));
        }

        $page = max(1, $request->query->getInt('page', 1));
        $size = min(100, max(1, $request->query->getInt('size', 20)));
        $history->refreshPending($user);
        $orders = $history->visible($user)
            ->orderBy('o.createdAt', 'DESC')->addOrderBy('o.id', 'ASC')
            ->setFirstResult(($page - 1) * $size)->setMaxResults($size)
            ->getQuery()->getResult();
        $total = (int) $history->visible($user)->select('COUNT(o.id)')->getQuery()->getSingleScalarResult();

        if ($orders === []) {
            return $this->private($responses->success([], ['pagination' => ['page' => $page, 'size' => $size, 'totalItems' => $total, 'totalPages' => (int) ceil($total / $size)]]));
        }

        $itemsByOrder = $this->groupByOrder($em->getRepository(OrderItem::class)->findBy(['order' => $orders]));
        $shipmentsByOrder = $this->groupByOrder($em->getRepository(Shipment::class)->findBy(['order' => $orders]));
        $paymentsByOrder = $this->groupByOrder($em->getRepository(Payment::class)->findBy(['order' => $orders]));
        $data = array_map(fn (CustomerOrder $order): array => $this->serialize($order, $itemsByOrder[$order->getId()] ?? [], $shipmentsByOrder[$order->getId()] ?? [], $paymentsByOrder[$order->getId()] ?? []), $orders);

        return $this->private($responses->success($data, ['pagination' => ['page' => $page, 'size' => $size, 'totalItems' => $total, 'totalPages' => (int) ceil($total / $size)]]));
    }

    #[Route('/{id}', name: 'show', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['GET'])]
    #[OA\Get(
        path: '/api/v1/account/orders/{id}',
        operationId: 'getAccountOrder',
        summary: 'Read one order owned by the authenticated customer',
        tags: ['Account'],
        security: [['Bearer' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        responses: [new OA\Response(response: 200, description: 'Owned order with immutable line snapshots and shipment status'), new OA\Response(response: 404, description: 'Order not found for this customer'), new OA\Response(response: 401, description: 'Authentication required')],
    )]
    public function show(string $id, CustomerOrderHistory $history, EntityManagerInterface $em, TokenStorageInterface $tokens, ApiResponseFactory $responses): JsonResponse
    {
        $user = $this->currentUser($tokens);
        if (!$user instanceof User) {
            return $this->private($responses->failure([['status' => '401', 'code' => 'authentication_required', 'message' => 'Authentication is required.']], Response::HTTP_UNAUTHORIZED));
        }

        $history->refreshPending($user);
        $order = $history->find($user, $id);
        if (!$order instanceof CustomerOrder) {
            return $this->private($responses->failure([['status' => '404', 'code' => 'not_found', 'message' => 'Order not found.']], Response::HTTP_NOT_FOUND));
        }

        $items = $em->getRepository(OrderItem::class)->findBy(['order' => $order], ['id' => 'ASC']);
        $shipments = $em->getRepository(Shipment::class)->findBy(['order' => $order], ['id' => 'ASC']);

        return $this->private($responses->success($this->serialize($order, $items, $shipments, $em->getRepository(Payment::class)->findBy(['order' => $order]))));
    }

    #[Route('/{id}/payment', name: 'payment_quote', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['GET'])]
    #[OA\Get(
        path: '/api/v1/account/orders/{id}/payment', operationId: 'getAccountOrderPayment', summary: 'Today\'s price and payment methods of an unpaid order, after reading its previous attempts again', tags: ['Account'], security: [['Bearer' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')), new OA\Parameter(name: 'lang', in: 'query', schema: new OA\Schema(type: 'string', enum: ['en', 'fr']))],
        responses: [new OA\Response(response: 200, description: 'Same shape as the cart checkout quote, with the order'), new OA\Response(response: 404, description: 'Order not found for this customer'), new OA\Response(response: 409, description: 'Already paid, still being checked, or no longer payable')],
    )]
    public function paymentQuote(string $id, Request $request, PaymentOrderService $orders, TokenStorageInterface $tokens, ApiResponseFactory $responses): JsonResponse
    {
        try {
            return $this->private($responses->success($orders->retryQuote($this->currentUser($tokens), $id, (string) $request->attributes->get('_api_locale', 'en'))));
        } catch (PaymentCheckoutException $exception) {
            return $this->refused($exception, $responses);
        }
    }

    #[Route('/{id}/payment', name: 'payment_retry', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['POST'])]
    #[OA\Post(
        path: '/api/v1/account/orders/{id}/payment', operationId: 'retryAccountOrderPayment', summary: 'Pay an unpaid order again, within 24 hours', tags: ['Account'], security: [['Bearer' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')), new OA\Parameter(name: 'Idempotency-Key', in: 'header', required: true, schema: new OA\Schema(type: 'string', minLength: 16, maxLength: 100))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/RetryOrderPaymentInput')),
        responses: [new OA\Response(response: 200, description: 'Same answer as a payment from the cart'), new OA\Response(response: 404, description: 'Order not found for this customer'), new OA\Response(response: 409, description: 'Already paid, total changed, stock or method unavailable'), new OA\Response(response: 422, description: 'Invalid payment details'), new OA\Response(response: 429, description: 'Too many attempts')],
    )]
    public function retryPayment(
        string $id,
        Request $request,
        #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] RetryOrderPaymentInput $input,
        PaymentOrderService $orders,
        TokenStorageInterface $tokens,
        ApiResponseFactory $responses,
        #[Autowire(service: 'limiter.mobile_money_payment_ip')] RateLimiterFactory $limiter,
    ): JsonResponse {
        $key = (string) $request->headers->get('Idempotency-Key', '');
        if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $key) !== 1) return $this->refused(new PaymentCheckoutException('idempotency_key_required', 'Provide a valid Idempotency-Key header.', 422), $responses);
        $limit = $limiter->create($request->getClientIp() ?? 'unknown')->consume(1);
        if (!$limit->isAccepted()) {
            $response = $this->refused(new PaymentCheckoutException('rate_limit_exceeded', 'Too many payment attempts. Please try again later.', 429), $responses);
            $response->headers->set('Retry-After', (string) max(1, $limit->getRetryAfter()->getTimestamp() - time()));

            return $response;
        }
        try {
            return $this->private($responses->success($orders->retry($this->currentUser($tokens), $id, $input, (string) $request->attributes->get('_api_locale', 'en'), $key)));
        } catch (PaymentCheckoutException $exception) {
            return $this->refused($exception, $responses);
        } catch (UniqueConstraintViolationException) {
            return $this->refused(new PaymentCheckoutException('idempotency_key_conflict', 'This checkout request has already been processed.', 409), $responses);
        }
    }

    private function refused(PaymentCheckoutException $exception, ApiResponseFactory $responses): JsonResponse
    {
        return $this->private($responses->failure([['status' => (string) $exception->httpStatus, 'code' => $exception->errorCode, 'message' => $exception->getMessage()]], $exception->httpStatus));
    }

    private function currentUser(TokenStorageInterface $tokens): ?User
    {
        $user = $tokens->getToken()?->getUser();
        return $user instanceof User ? $user : null;
    }

    /** @param list<OrderItem|Shipment|Payment> $records @return array<string, list<OrderItem|Shipment|Payment>> */
    private function groupByOrder(array $records): array
    {
        $grouped = [];
        foreach ($records as $record) {
            $grouped[$record->getOrder()->getId()][] = $record;
        }

        return $grouped;
    }

    /** @param list<OrderItem> $items @param list<Shipment> $shipments @param list<Payment> $payments @return array<string, mixed> */
    private function serialize(CustomerOrder $order, array $items, array $shipments, array $payments): array
    {
        return [
            'id' => $order->getId(),
            'orderNumber' => $order->getOrderNumber(),
            'status' => $order->getStatus(),
            'payment' => CustomerOrderHistory::paymentState($order, $payments),
            'currency' => $order->getCurrency(),
            'amounts' => [
                'subtotalMinor' => $order->getSubtotalMinor(),
                'discountMinor' => $order->getDiscountMinor(),
                'shippingMinor' => $order->getShippingMinor(),
                'totalMinor' => $order->getTotalMinor(),
            ],
            'createdAt' => $order->getCreatedAt()->format(DATE_ATOM),
            'items' => array_map(static fn (OrderItem $item): array => [
                'productId' => $item->getProductId(),
                'variantId' => $item->getVariantId(),
                'productName' => $item->getProductName(),
                'variantLabel' => $item->getVariantLabel(),
                'sku' => $item->getSku(),
                'variantOptions' => $item->getVariantOptions(),
                'unitPriceMinor' => $item->getUnitPriceMinor(),
                'quantity' => $item->getQuantity(),
                'lineTotalMinor' => $item->getLineTotalMinor(),
                'currency' => $item->getCurrency(),
            ], $items),
            'shipments' => array_map(static fn (Shipment $shipment): array => [
                'id' => $shipment->getId(),
                'methodCode' => $shipment->getMethodCode(),
                'carrier' => $shipment->getCarrier(),
                'trackingNumber' => $shipment->getTrackingNumber(),
                'status' => $shipment->getStatus(),
                'cost' => ['amountMinor' => $shipment->getCostMinor(), 'currency' => $shipment->getCurrency()],
                'shippedAt' => $shipment->getShippedAt()?->format(DATE_ATOM),
                'deliveredAt' => $shipment->getDeliveredAt()?->format(DATE_ATOM),
            ], $shipments),
        ];
    }

    private function private(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }
}
