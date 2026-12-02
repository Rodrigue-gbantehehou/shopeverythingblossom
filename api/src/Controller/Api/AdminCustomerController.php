<?php

namespace App\Controller\Api;

use App\Entity\User;
use App\Service\ApiResponseFactory;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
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
