<?php

namespace App\Controller\Api;

use App\Entity\CustomerOrder;
use App\Entity\OrderItem;
use App\Entity\Shipment;
use App\Entity\User;
use App\Service\ApiResponseFactory;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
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
        summary: 'List the authenticated customer orders',
        tags: ['Account'],
        security: [['Bearer' => []]],
        parameters: [
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)),
            new OA\Parameter(name: 'size', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 20)),
        ],
        responses: [new OA\Response(response: 200, description: 'Paginated orders owned by the authenticated customer'), new OA\Response(response: 401, description: 'Authentication required')],
    )]
    public function list(Request $request, EntityManagerInterface $em, TokenStorageInterface $tokens, ApiResponseFactory $responses): JsonResponse
    {
        $user = $this->currentUser($tokens);
        if (!$user instanceof User) {
            return $this->private($responses->failure([['status' => '401', 'code' => 'authentication_required', 'message' => 'Authentication is required.']], Response::HTTP_UNAUTHORIZED));
        }

        $page = max(1, $request->query->getInt('page', 1));
        $size = min(100, max(1, $request->query->getInt('size', 20)));
        $orders = $em->getRepository(CustomerOrder::class)->createQueryBuilder('o')
            ->andWhere('o.customer = :customer')->setParameter('customer', $user)
            ->orderBy('o.createdAt', 'DESC')->addOrderBy('o.id', 'ASC')
            ->setFirstResult(($page - 1) * $size)->setMaxResults($size)
            ->getQuery()->getResult();
        $total = (int) $em->getRepository(CustomerOrder::class)->createQueryBuilder('o')
            ->select('COUNT(o.id)')->andWhere('o.customer = :customer')->setParameter('customer', $user)
            ->getQuery()->getSingleScalarResult();

        if ($orders === []) {
            return $this->private($responses->success([], ['pagination' => ['page' => $page, 'size' => $size, 'totalItems' => $total, 'totalPages' => (int) ceil($total / $size)]]));
        }

        $itemsByOrder = $this->groupByOrder($em->getRepository(OrderItem::class)->findBy(['order' => $orders]));
        $shipmentsByOrder = $this->groupByOrder($em->getRepository(Shipment::class)->findBy(['order' => $orders]));
        $data = array_map(fn (CustomerOrder $order): array => $this->serialize($order, $itemsByOrder[$order->getId()] ?? [], $shipmentsByOrder[$order->getId()] ?? []), $orders);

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
    public function show(string $id, EntityManagerInterface $em, TokenStorageInterface $tokens, ApiResponseFactory $responses): JsonResponse
    {
        $user = $this->currentUser($tokens);
        if (!$user instanceof User) {
            return $this->private($responses->failure([['status' => '401', 'code' => 'authentication_required', 'message' => 'Authentication is required.']], Response::HTTP_UNAUTHORIZED));
        }

        $order = $em->getRepository(CustomerOrder::class)->findOneBy(['id' => strtolower($id), 'customer' => $user]);
        if (!$order instanceof CustomerOrder) {
            return $this->private($responses->failure([['status' => '404', 'code' => 'not_found', 'message' => 'Order not found.']], Response::HTTP_NOT_FOUND));
        }

        $items = $em->getRepository(OrderItem::class)->findBy(['order' => $order], ['id' => 'ASC']);
        $shipments = $em->getRepository(Shipment::class)->findBy(['order' => $order], ['id' => 'ASC']);

        return $this->private($responses->success($this->serialize($order, $items, $shipments)));
    }

    private function currentUser(TokenStorageInterface $tokens): ?User
    {
        $user = $tokens->getToken()?->getUser();
        return $user instanceof User ? $user : null;
    }

    /** @param list<OrderItem|Shipment> $records @return array<string, list<OrderItem|Shipment>> */
    private function groupByOrder(array $records): array
    {
        $grouped = [];
        foreach ($records as $record) {
            $grouped[$record->getOrder()->getId()][] = $record;
        }

        return $grouped;
    }

    /** @param list<OrderItem> $items @param list<Shipment> $shipments @return array<string, mixed> */
    private function serialize(CustomerOrder $order, array $items, array $shipments): array
    {
        return [
            'id' => $order->getId(),
            'orderNumber' => $order->getOrderNumber(),
            'status' => $order->getStatus(),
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
