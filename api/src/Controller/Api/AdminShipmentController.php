<?php

namespace App\Controller\Api;

use App\Dto\CreateShipmentInput;
use App\Dto\UpdateShipmentInput;
use App\Entity\CustomerOrder;
use App\Entity\Shipment;
use App\Service\ApiResponseFactory;
use App\Service\OrderFulfilmentService;
use App\Service\ShipmentStatusEmailNotifier;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin', name: 'api_v1_admin_shipments_')]
final class AdminShipmentController
{
    #[Route('/orders/{orderId}/shipments', name: 'list_for_order', requirements: ['orderId' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['GET'])]
    #[IsGranted('permission.orders.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(path: '/api/v1/admin/orders/{orderId}/shipments', operationId: 'listAdminOrderShipments', summary: 'List shipment records for an order', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'orderId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))], responses: [new OA\Response(response: 200, description: 'Shipment records'), new OA\Response(response: 404, description: 'Order not found')])]
    public function listForOrder(string $orderId, EntityManagerInterface $em, ApiResponseFactory $responses): JsonResponse
    {
        $order = $em->find(CustomerOrder::class, strtolower($orderId));
        if (!$order instanceof CustomerOrder) {
            return $this->private($responses->failure([['status' => '404', 'code' => 'not_found', 'message' => 'Order not found.']], Response::HTTP_NOT_FOUND));
        }

        $shipments = $em->getRepository(Shipment::class)->findBy(['order' => $order], ['id' => 'ASC']);
        return $this->private($responses->success(array_map($this->serialize(...), $shipments)));
    }

    #[Route('/orders/{orderId}/shipments', name: 'create_for_order', requirements: ['orderId' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['POST'])]
    #[IsGranted('permission.orders.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Post(path: '/api/v1/admin/orders/{orderId}/shipments', operationId: 'createAdminOrderShipment', summary: 'Record an order shipment with operator-confirmed method and cost', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'orderId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/CreateShipmentInput')), responses: [new OA\Response(response: 201, description: 'Shipment recorded in pending status'), new OA\Response(response: 404, description: 'Order not found'), new OA\Response(response: 422, description: 'Invalid shipment data')])]
    public function createForOrder(
        string $orderId,
        #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] CreateShipmentInput $input,
        EntityManagerInterface $em,
        ApiResponseFactory $responses,
        OrderFulfilmentService $fulfilment,
    ): JsonResponse {
        $order = $em->find(CustomerOrder::class, strtolower($orderId));
        if (!$order instanceof CustomerOrder) {
            return $this->private($responses->failure([['status' => '404', 'code' => 'not_found', 'message' => 'Order not found.']], Response::HTTP_NOT_FOUND));
        }

        $shipment = $em->wrapInTransaction(function () use ($em, $order, $input, $fulfilment): ?Shipment {
            if (!$fulfilment->lockForShipping($order)) return null;
            $shipment = new Shipment($order, trim($input->methodCode), $input->costMinor, $input->currency);
            $em->persist($shipment);

            return $shipment;
        });
        if ($shipment === null) return $this->notShippable($responses);

        return $this->private($responses->success($this->serialize($shipment), [], Response::HTTP_CREATED));
    }

    #[Route('/shipments/{id}', name: 'update', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['PUT'])]
    #[IsGranted('permission.orders.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Put(path: '/api/v1/admin/shipments/{id}', operationId: 'updateAdminShipment', summary: 'Update shipment tracking data and advance its status', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/UpdateShipmentInput')), responses: [new OA\Response(response: 200, description: 'Shipment updated'), new OA\Response(response: 404, description: 'Shipment not found'), new OA\Response(response: 409, description: 'Invalid status transition'), new OA\Response(response: 422, description: 'Invalid shipment data')])]
    public function update(
        string $id,
        #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] UpdateShipmentInput $input,
        EntityManagerInterface $em,
        ApiResponseFactory $responses,
        ShipmentStatusEmailNotifier $notifications,
        OrderFulfilmentService $fulfilment,
    ): JsonResponse {
        $shipment = $em->find(Shipment::class, strtolower($id));
        if (!$shipment instanceof Shipment) {
            return $this->private($responses->failure([['status' => '404', 'code' => 'not_found', 'message' => 'Shipment not found.']], Response::HTTP_NOT_FOUND));
        }

        $previousStatus = $shipment->getStatus();
        $em->beginTransaction();
        // The order may have been cancelled, here or by somebody else.
        if (!$fulfilment->lockForShipping($shipment->getOrder()) && $input->status !== $previousStatus) {
            $em->rollback();

            return $this->notShippable($responses);
        }
        $shipment->setCarrier($input->carrier === null ? null : trim($input->carrier));
        $shipment->setTrackingNumber($input->trackingNumber === null ? null : trim($input->trackingNumber));
        try {
            $shipment->transitionTo($input->status);
        } catch (\DomainException $exception) {
            $em->rollback();

            return $this->private($responses->failure([['status' => '409', 'code' => 'invalid_shipment_transition', 'message' => 'Shipment status can only progress from pending to shipped and from shipped to delivered.']], Response::HTTP_CONFLICT));
        }

        try {
            $em->flush();
            $fulfilment->syncStatus($shipment->getOrder());
            $em->commit();
        } catch (\Throwable $exception) {
            $em->rollback();
            throw $exception;
        }
        if ($shipment->getStatus() !== $previousStatus && in_array($shipment->getStatus(), ['shipped', 'delivered'], true)) {
            $notifications->notify($shipment);
        }

        return $this->private($responses->success($this->serialize($shipment)));
    }

    private function notShippable(ApiResponseFactory $responses): JsonResponse
    {
        return $this->private($responses->failure([['status' => '409', 'code' => 'order_not_shippable', 'message' => 'Only a paid order can be shipped.']], Response::HTTP_CONFLICT));
    }

    /** @return array<string, mixed> */
    private function serialize(Shipment $shipment): array
    {
        return [
            'id' => $shipment->getId(),
            'orderId' => $shipment->getOrder()->getId(),
            'orderNumber' => $shipment->getOrder()->getOrderNumber(),
            'methodCode' => $shipment->getMethodCode(),
            'carrier' => $shipment->getCarrier(),
            'trackingNumber' => $shipment->getTrackingNumber(),
            'status' => $shipment->getStatus(),
            'cost' => ['amountMinor' => $shipment->getCostMinor(), 'currency' => $shipment->getCurrency()],
            'shippedAt' => $shipment->getShippedAt()?->format(DATE_ATOM),
            'deliveredAt' => $shipment->getDeliveredAt()?->format(DATE_ATOM),
        ];
    }

    private function private(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }
}
