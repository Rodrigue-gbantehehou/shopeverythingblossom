<?php

namespace App\Controller\Api;

use App\Entity\CustomerOrder;
use App\Entity\InventoryStock;
use App\Entity\OrderItem;
use App\Entity\User;
use App\Service\ApiResponseFactory;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin/dashboard', name: 'api_v1_admin_dashboard_')]
final class AdminDashboardController
{
    #[Route('', name: 'summary', methods: ['GET'])]
    #[IsGranted('permission.dashboard.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(path: '/api/v1/admin/dashboard', operationId: 'getAdminDashboard', summary: 'Get aggregate administration metrics', tags: ['Administration'], security: [['Bearer' => []]], responses: [new OA\Response(response: 200, description: 'Order, customer, inventory and sales aggregates')])]
    public function summary(EntityManagerInterface $em, ApiResponseFactory $responses): JsonResponse
    {
        $orderRepo = $em->getRepository(CustomerOrder::class);
        $ordersByStatus = $orderRepo->createQueryBuilder('o')
            ->select('o.status AS status, COUNT(o.id) AS count')
            ->groupBy('o.status')->orderBy('o.status', 'ASC')->getQuery()->getArrayResult();
        $salesByCurrency = $orderRepo->createQueryBuilder('o')
            ->select('o.currency AS currency, SUM(o.totalMinor) AS totalMinor, COUNT(o.id) AS orderCount')
            ->groupBy('o.currency')->orderBy('o.currency', 'ASC')->getQuery()->getArrayResult();
        $bestSellers = $em->getRepository(OrderItem::class)->createQueryBuilder('i')
            ->select('i.productId AS productId, i.productName AS productName, SUM(i.quantity) AS quantitySold')
            ->groupBy('i.productId, i.productName')->orderBy('quantitySold', 'DESC')->addOrderBy('i.productName', 'ASC')
            ->setMaxResults(5)->getQuery()->getArrayResult();
        $zeroAvailable = (int) $em->getRepository(InventoryStock::class)->createQueryBuilder('s')
            ->select('COUNT(s.id)')->where('s.onHand <= s.reserved')->getQuery()->getSingleScalarResult();
        $customers = (int) $em->getRepository(User::class)->createQueryBuilder('u')
            ->select('COUNT(u.id)')->getQuery()->getSingleScalarResult();

        $response = $responses->success([
            'ordersByStatus' => array_map(static fn (array $row): array => ['status' => $row['status'], 'count' => (int) $row['count']], $ordersByStatus),
            'salesByCurrency' => array_map(static fn (array $row): array => ['currency' => $row['currency'], 'totalMinor' => (int) $row['totalMinor'], 'orderCount' => (int) $row['orderCount']], $salesByCurrency),
            'customerCount' => $customers,
            'bestSellers' => array_map(static fn (array $row): array => ['productId' => $row['productId'], 'productName' => $row['productName'], 'quantitySold' => (int) $row['quantitySold']], $bestSellers),
            'zeroAvailableVariantCount' => $zeroAvailable,
        ]);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
