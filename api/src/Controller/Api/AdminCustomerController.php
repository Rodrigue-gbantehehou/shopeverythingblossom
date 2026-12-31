<?php

namespace App\Controller\Api;

use App\Entity\User;
use App\Entity\CustomerOrder;
use App\Exception\AccessManagementException;
use App\Service\AccessManagementService;
use App\Service\ApiResponseFactory;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin/customers', name: 'api_v1_admin_customers_')]
final class AdminCustomerController
{
    #[Route('', name: 'list', methods: ['GET'])]
    #[IsGranted('permission.customers.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(path: '/api/v1/admin/customers', operationId: 'listAdminCustomers', summary: 'List customer accounts', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)), new OA\Parameter(name: 'size', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 50))], responses: [new OA\Response(response: 200, description: 'Paginated customer accounts')])]
    public function list(Request $request, EntityManagerInterface $em, ApiResponseFactory $responses): JsonResponse
    {
        $page=max(1,$request->query->getInt('page',1));$size=min(100,max(1,$request->query->getInt('size',50)));
        $repo=$em->getRepository(User::class);
        $items=$repo->createQueryBuilder('u')->orderBy('u.createdAt','DESC')->addOrderBy('u.id','ASC')->setFirstResult(($page-1)*$size)->setMaxResults($size)->getQuery()->getResult();
        $total=(int)$repo->createQueryBuilder('u')->select('COUNT(u.id)')->getQuery()->getSingleScalarResult();
        return $this->private($responses->success(array_map($this->serialize(...),$items),['pagination'=>['page'=>$page,'size'=>$size,'totalItems'=>$total,'totalPages'=>(int)ceil($total/$size)]]));
    }

    #[Route('/{id}', name: 'show', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['GET'])]
    #[IsGranted('permission.customers.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(path: '/api/v1/admin/customers/{id}', operationId: 'getAdminCustomer', summary: 'Get a customer account', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))], responses: [new OA\Response(response: 200, description: 'Customer account'), new OA\Response(response: 404, description: 'Customer not found')])]
    public function show(string $id, EntityManagerInterface $em, ApiResponseFactory $responses): JsonResponse
    {
        $user=$em->find(User::class,strtolower($id));
        if(!$user)return $this->private($responses->failure([['status'=>'404','code'=>'not_found','message'=>'Customer not found.']],404));
        return $this->private($responses->success($this->serialize($user)));
    }

    #[Route('/{id}/orders', name: 'orders', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['GET'])]
    #[IsGranted('permission.orders.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(path: '/api/v1/admin/customers/{id}/orders', operationId: 'listAdminCustomerOrders', summary: 'List order snapshots for a customer', description: 'Returns paginated order summaries without address or payment details. Use the admin order detail route for line-item snapshots.', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')), new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)), new OA\Parameter(name: 'size', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 50))], responses: [new OA\Response(response: 200, description: 'Paginated customer order snapshots'), new OA\Response(response: 404, description: 'Customer not found')])]
    public function orders(string $id, Request $request, EntityManagerInterface $em, ApiResponseFactory $responses): JsonResponse
    {
        $user = $em->find(User::class, strtolower($id));
        if (!$user) {
            return $this->private($responses->failure([['status' => '404', 'code' => 'not_found', 'message' => 'Customer not found.']], Response::HTTP_NOT_FOUND));
        }

        $page = max(1, $request->query->getInt('page', 1));
        $size = min(100, max(1, $request->query->getInt('size', 50)));
        $repository = $em->getRepository(CustomerOrder::class);
        $orders = $repository->createQueryBuilder('o')
            ->andWhere('o.customer = :customer')
            ->setParameter('customer', $user)
            ->orderBy('o.createdAt', 'DESC')
            ->addOrderBy('o.id', 'ASC')
            ->setFirstResult(($page - 1) * $size)
            ->setMaxResults($size)
            ->getQuery()
            ->getResult();
        $total = (int) $repository->createQueryBuilder('o')
            ->select('COUNT(o.id)')
            ->andWhere('o.customer = :customer')
            ->setParameter('customer', $user)
            ->getQuery()
            ->getSingleScalarResult();

        $items = array_map(static fn (CustomerOrder $order): array => [
            'id' => $order->getId(),
            'orderNumber' => $order->getOrderNumber(),
            'customerId' => $user->getId(),
            'status' => $order->getStatus(),
            'currency' => $order->getCurrency(),
            'subtotalMinor' => $order->getSubtotalMinor(),
            'discountMinor' => $order->getDiscountMinor(),
            'shippingMinor' => $order->getShippingMinor(),
            'totalMinor' => $order->getTotalMinor(),
            'createdAt' => $order->getCreatedAt()->format(DATE_ATOM),
        ], $orders);

        return $this->private($responses->success($items, ['pagination' => ['page' => $page, 'size' => $size, 'totalItems' => $total, 'totalPages' => (int) ceil($total / $size)]]));
    }

    #[Route('/{id}', name: 'update_status', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['PUT'])]
    #[IsGranted('permission.customers.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Put(path: '/api/v1/admin/customers/{id}', operationId: 'updateAdminCustomerStatus', summary: 'Activate or deactivate a customer account', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(type: 'object', required: ['active'], properties: [new OA\Property(property: 'active', type: 'boolean')])), responses: [new OA\Response(response: 200, description: 'Customer status updated'), new OA\Response(response: 404, description: 'Customer not found'), new OA\Response(response: 403, description: 'The account has rights the signed-in account does not have'), new OA\Response(response: 409, description: 'Own account, or last administrator'), new OA\Response(response: 422, description: 'Invalid status')])]
    public function updateStatus(string $id, Request $request, #[CurrentUser] User $actor, AccessManagementService $access, ApiResponseFactory $responses): JsonResponse
    {
        try {
            $payload = $request->toArray();
        } catch (\Throwable) {
            $payload = [];
        }
        if (!is_bool($payload['active'] ?? null) || array_diff(array_keys($payload), ['active']) !== []) {
            return $this->private($responses->failure([['status' => '422', 'code' => 'invalid_customer_status', 'field' => 'active', 'message' => 'An active boolean is required.']], Response::HTTP_UNPROCESSABLE_ENTITY));
        }
        try {
            $user = $access->setAccountActive($actor, strtolower($id), $payload['active']);
        } catch (AccessManagementException $exception) {
            return $this->private($responses->failure([['status' => (string) $exception->httpStatus, 'code' => $exception->errorCode, 'message' => $exception->getMessage()]], $exception->httpStatus));
        }
        if ($user === null) {
            return $this->private($responses->failure([['status' => '404', 'code' => 'not_found', 'message' => 'Customer not found.']], Response::HTTP_NOT_FOUND));
        }

        return $this->private($responses->success($this->serialize($user)));
    }

    /** @return array<string,mixed> */
    private function serialize(User $user): array
    {
        return ['id'=>$user->getId(),'email'=>$user->getEmail(),'active'=>$user->isActive(),'emailVerified'=>$user->getEmailVerifiedAt()!==null,'createdAt'=>$user->getCreatedAt()->format(DATE_ATOM)];
    }

    private function private(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control','private, no-store');
        return $response;
    }
}
