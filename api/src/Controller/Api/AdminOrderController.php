<?php

namespace App\Controller\Api;

use App\Dto\CancelOrderInput;
use App\Dto\RecordRefundInput;
use App\Entity\CustomerOrder;
use App\Entity\OrderItem;
use App\Entity\Payment;
use App\Exception\OrderActionException;
use App\Service\ApiResponseFactory;
use App\Service\OrderCancellationService;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin/orders', name: 'api_v1_admin_orders_')]
final class AdminOrderController
{
    #[Route('', name: 'list', methods: ['GET'])]
    #[IsGranted('permission.orders.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(path: '/api/v1/admin/orders', operationId: 'listAdminOrders', summary: 'List orders with the recipient name (full address in the order detail)', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)), new OA\Parameter(name: 'size', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 50))], responses: [new OA\Response(response: 200, description: 'Paginated order snapshots')])]
    public function list(Request $request, EntityManagerInterface $em, ApiResponseFactory $responses): JsonResponse
    {
        $page=max(1,$request->query->getInt('page',1));$size=min(100,max(1,$request->query->getInt('size',50)));$repo=$em->getRepository(CustomerOrder::class);
        $orders=$repo->createQueryBuilder('o')->orderBy('o.createdAt','DESC')->addOrderBy('o.id','ASC')->setFirstResult(($page-1)*$size)->setMaxResults($size)->getQuery()->getResult();
        $total=(int)$repo->createQueryBuilder('o')->select('COUNT(o.id)')->getQuery()->getSingleScalarResult();
        return $this->private($responses->success(array_map(fn(CustomerOrder $o)=>$this->data($o,false),$orders),['pagination'=>['page'=>$page,'size'=>$size,'totalItems'=>$total,'totalPages'=>(int)ceil($total/$size)]]));
    }

    #[Route('/{id}', name: 'show', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['GET'])]
    #[IsGranted('permission.orders.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(path: '/api/v1/admin/orders/{id}', operationId: 'getAdminOrder', summary: 'Get an order with its items, delivery address, payment attempts and history', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))], responses: [new OA\Response(response: 200, description: 'Order snapshot'), new OA\Response(response: 404, description: 'Order not found')])]
    public function show(string $id, EntityManagerInterface $em, ApiResponseFactory $responses, OrderCancellationService $cancellation): JsonResponse
    {
        return $this->detail($id, $em, $responses, $cancellation);
    }

    #[Route('/{id}/cancellation', name: 'cancel', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['POST'])]
    #[IsGranted('permission.orders.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Post(path: '/api/v1/admin/orders/{id}/cancellation', operationId: 'cancelAdminOrder', summary: 'Cancel an order that is not shipped. A paid order becomes "refund due": no money is sent', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/CancelOrderInput')), responses: [new OA\Response(response: 200, description: 'Updated order'), new OA\Response(response: 404, description: 'Order not found'), new OA\Response(response: 409, description: 'Already shipped, changed meanwhile, just paid, or FeexPay cannot be read'), new OA\Response(response: 422, description: 'Invalid reason')])]
    public function cancel(string $id, #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] CancelOrderInput $input, EntityManagerInterface $em, ApiResponseFactory $responses, OrderCancellationService $cancellation): JsonResponse
    {
        try {
            $cancellation->cancel(strtolower($id), $input->reason, $input->expectedStatus);
        } catch (OrderActionException $exception) {
            return $this->refused($exception, $responses);
        }

        return $this->detail($id, $em, $responses, $cancellation);
    }

    #[Route('/{id}/refunds', name: 'refund', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['POST'])]
    #[IsGranted('permission.orders.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Post(path: '/api/v1/admin/orders/{id}/refunds', operationId: 'recordAdminOrderRefund', summary: 'Record a refund that the store already made outside the site. No money is sent', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/RecordRefundInput')), responses: [new OA\Response(response: 200, description: 'Updated order'), new OA\Response(response: 404, description: 'Order or payment not found'), new OA\Response(response: 409, description: 'Already refunded, or nothing to refund'), new OA\Response(response: 422, description: 'Invalid amount, date, method or reference')])]
    public function refund(string $id, #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] RecordRefundInput $input, EntityManagerInterface $em, ApiResponseFactory $responses, OrderCancellationService $cancellation): JsonResponse
    {
        try {
            $cancellation->recordRefund(strtolower($id), $input);
        } catch (OrderActionException $exception) {
            return $this->refused($exception, $responses);
        }

        return $this->detail($id, $em, $responses, $cancellation);
    }

    private function refused(OrderActionException $exception, ApiResponseFactory $responses): JsonResponse
    {
        return $this->private($responses->failure([['status' => (string) $exception->httpStatus, 'code' => $exception->errorCode, 'message' => $exception->getMessage()]], $exception->httpStatus));
    }

    private function detail(string $id, EntityManagerInterface $em, ApiResponseFactory $responses, OrderCancellationService $cancellation): JsonResponse
    {
        $order=$em->find(CustomerOrder::class,strtolower($id));
        if(!$order)return $this->private($responses->failure([['status'=>'404','code'=>'not_found','message'=>'Order not found.']],404));
        return $this->private($responses->success($this->data($order,true)+['payments'=>$this->payments($order,$em,$cancellation),'canCancel'=>OrderCancellationService::canCancel($order)]));
    }

    /** @return array<string,mixed> */
    private function data(CustomerOrder $order,bool $includeItems): array
    {
        $result=['id'=>$order->getId(),'orderNumber'=>$order->getOrderNumber(),'customerId'=>$order->getCustomer()?->getId(),'status'=>$order->getStatus(),'currency'=>$order->getCurrency(),'subtotalMinor'=>$order->getSubtotalMinor(),'discountMinor'=>$order->getDiscountMinor(),'shippingMinor'=>$order->getShippingMinor(),'totalMinor'=>$order->getTotalMinor(),'createdAt'=>$order->getCreatedAt()->format(DATE_ATOM),'customerName'=>$order->getShippingAddress()?->getRecipientName()];
        if($includeItems) {
            $address=$order->getShippingAddress();
            $result['email']=$order->getEmail();
            $result['shippingAddress']=$address===null?null:['recipientName'=>$address->getRecipientName(),'phone'=>$address->getPhone(),'countryCode'=>$address->getCountryCode(),'city'=>$address->getCity(),'region'=>$address->getRegion(),'addressLine1'=>$address->getAddressLine1(),'addressLine2'=>$address->getAddressLine2(),'postalCode'=>$address->getPostalCode()];
            $result['items']=array_map(static fn(OrderItem $i)=>['productId'=>$i->getProductId(),'variantId'=>$i->getVariantId(),'productName'=>$i->getProductName(),'variantLabel'=>$i->getVariantLabel(),'sku'=>$i->getSku(),'variantOptions'=>$i->getVariantOptions(),'unitPriceMinor'=>$i->getUnitPriceMinor(),'quantity'=>$i->getQuantity(),'lineTotalMinor'=>$i->getLineTotalMinor(),'currency'=>$i->getCurrency()],$order->getItems()->toArray());
            $result['statusHistory']=array_map(static fn($entry)=>['status'=>$entry->getStatus(),'note'=>$entry->getNote(),'createdAt'=>$entry->getCreatedAt()->format(DATE_ATOM)],$order->getStatusHistory()->toArray());
        }
        return $result;
    }

    /** Payment attempts, oldest first. Payer phone, keys and raw provider data are left out. @return list<array<string,mixed>> */
    private function payments(CustomerOrder $order,EntityManagerInterface $em,OrderCancellationService $cancellation): array
    {
        $payments=$em->getRepository(Payment::class)->findBy(['order'=>$order],['createdAt'=>'ASC']);
        $refunds=$cancellation->refunds($payments);
        return array_map(static fn(Payment $p)=>['id'=>$p->getId(),'provider'=>$p->getProvider(),'channel'=>$p->getChannel(),'channelName'=>$p->getChannel()===null?null:['en'=>\App\Payment\FeexPayCatalog::label($p->getChannel(),'en'),'fr'=>\App\Payment\FeexPayCatalog::label($p->getChannel(),'fr')],'reference'=>$p->getProviderReference(),'status'=>$p->getStatus(),'failureCode'=>$p->getFailureCode(),'amountMinor'=>$p->getAmountMinor(),'currency'=>$p->getCurrency(),'chargedMinor'=>$p->getChargedMinor(),'ngnPerThousandXof'=>$p->getExchangeRate()===null?null:\App\Service\NairaRateService::format($p->getExchangeRate()),'rateDate'=>$p->getExchangeRateDate()?->format(DATE_ATOM),'createdAt'=>$p->getCreatedAt()->format(DATE_ATOM),'refundDue'=>OrderCancellationService::isRefundDue($order,$p,$refunds[$p->getId()]??null),'refund'=>($refund=$refunds[$p->getId()]??null)===null?null:['amountMinor'=>$refund->getAmountMinor(),'currency'=>$refund->getCurrency(),'refundedOn'=>$refund->getRefundedOn()->format('Y-m-d'),'method'=>$refund->getMethod(),'reference'=>$refund->getReference()]],$payments);
    }

    private function private(JsonResponse $response): JsonResponse { $response->headers->set('Cache-Control','private, no-store');return $response; }
}
