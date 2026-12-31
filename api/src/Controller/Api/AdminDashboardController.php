<?php

namespace App\Controller\Api;

use App\Entity\ContactMessage;
use App\Entity\CustomerOrder;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\ProductReview;
use App\Entity\User;
use App\Payment\FeexPayCatalog;
use App\Service\ApiResponseFactory;
use App\Service\CommerceSettingsService;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin/dashboard', name: 'api_v1_admin_dashboard_')]
final class AdminDashboardController
{
    /** Sales: paid orders, without those cancelled or refunded. */
    private const PAID_STATUSES = ['processing', 'paid_stock_review', 'shipped', 'delivered'];
    private const LOW_STOCK_THRESHOLD = 5;
    private const SHOP_TIMEZONE = 'Africa/Porto-Novo';

    #[Route('', name: 'summary', methods: ['GET'])]
    #[IsGranted('permission.dashboard.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(path: '/api/v1/admin/dashboard', operationId: 'getAdminDashboard', summary: 'Get aggregate administration metrics', tags: ['Administration'], security: [['Bearer' => []]], responses: [new OA\Response(response: 200, description: 'Order and customer aggregates')])]
    public function summary(EntityManagerInterface $em, ApiResponseFactory $responses, CommerceSettingsService $commerce): JsonResponse
    {
        $orderRepo = $em->getRepository(CustomerOrder::class);
        $ordersByStatus = $orderRepo->createQueryBuilder('o')
            ->select('o.status AS status, COUNT(o.id) AS count')
            ->groupBy('o.status')->orderBy('o.status', 'ASC')->getQuery()->getArrayResult();
        $salesByCurrency = $orderRepo->createQueryBuilder('o')
            ->select('o.currency AS currency, SUM(o.totalMinor) AS totalMinor, COUNT(o.id) AS orderCount')
            ->where('o.status IN (:paid)')->setParameter('paid', self::PAID_STATUSES)
            ->groupBy('o.currency')->orderBy('o.currency', 'ASC')->getQuery()->getArrayResult();
        $bestSellers = $em->getRepository(OrderItem::class)->createQueryBuilder('i')
            ->select('i.productId AS productId, i.productName AS productName, SUM(i.quantity) AS quantitySold')
            ->join('i.order', 'o')->where('o.status IN (:paid)')->setParameter('paid', self::PAID_STATUSES)
            ->groupBy('i.productId, i.productName')->orderBy('quantitySold', 'DESC')->addOrderBy('i.productName', 'ASC')
            ->setMaxResults(5)->getQuery()->getArrayResult();
        $customers = (int) $em->getRepository(User::class)->createQueryBuilder('u')
            ->select('COUNT(u.id)')->getQuery()->getSingleScalarResult();
        $activeProducts = $em->getRepository(Product::class)->countActive();

        $zone = new \DateTimeZone(self::SHOP_TIMEZONE);
        $now = new \DateTimeImmutable('now', $zone);
        $periodStarts = [
            'today' => $now->setTime(0, 0),
            'week' => $now->modify('monday this week')->setTime(0, 0),
            'month' => $now->modify('first day of this month')->setTime(0, 0),
        ];
        $salesByPeriod = [];
        foreach ($periodStarts as $period => $start) {
            $row = $orderRepo->createQueryBuilder('o')
                ->select('COALESCE(SUM(o.totalMinor), 0) AS totalMinor, COUNT(o.id) AS orderCount')
                ->where('o.status IN (:paid)')->andWhere('o.createdAt >= :start')
                ->setParameter('paid', self::PAID_STATUSES)
                ->setParameter('start', $start->setTimezone(new \DateTimeZone(date_default_timezone_get())))
                ->getQuery()->getSingleResult();
            $salesByPeriod[$period] = ['totalMinor' => (int) $row['totalMinor'], 'orderCount' => (int) $row['orderCount']];
        }
        $dailySales = [];
        for ($offset = 6; $offset >= 0; --$offset) {
            $dayStart = $now->setTime(0, 0)->modify(sprintf('-%d days', $offset));
            $row = $orderRepo->createQueryBuilder('o')
                ->select('COALESCE(SUM(o.totalMinor), 0) AS totalMinor, COUNT(o.id) AS orderCount')
                ->where('o.status IN (:paid)')->andWhere('o.createdAt >= :start')->andWhere('o.createdAt < :end')
                ->setParameter('paid', self::PAID_STATUSES)
                ->setParameter('start', $dayStart->setTimezone(new \DateTimeZone(date_default_timezone_get())))
                ->setParameter('end', $dayStart->modify('+1 day')->setTimezone(new \DateTimeZone(date_default_timezone_get())))
                ->getQuery()->getSingleResult();
            $dailySales[] = ['date' => $dayStart->format('Y-m-d'), 'totalMinor' => (int) $row['totalMinor'], 'orderCount' => (int) $row['orderCount']];
        }
        $recentOrders = array_map(static fn (CustomerOrder $order): array => [
            'id' => (string) $order->getId(),
            'orderNumber' => $order->getOrderNumber(),
            'customerName' => $order->getShippingAddress()?->getRecipientName(),
            'status' => $order->getStatus(),
            'totalMinor' => $order->getTotalMinor(),
            'currency' => $order->getCurrency(),
            'createdAt' => $order->getCreatedAt()->format(\DATE_ATOM),
        ], $orderRepo->findBy([], ['createdAt' => 'DESC'], 5));
        $lowStock = array_map(static fn (Product $product): array => [
            'id' => (string) $product->getId(),
            'slug' => $product->getSlug(),
            'names' => array_reduce($product->getTranslations()->toArray(), static fn (array $names, $translation): array => $names + [$translation->getLocale() => $translation->getName()], []),
            'stockQuantity' => $product->getStockQuantity(),
        ], $em->getRepository(Product::class)->createQueryBuilder('p')
            ->where('p.active = true')->andWhere('p.stockQuantity <= :threshold')
            ->setParameter('threshold', self::LOW_STOCK_THRESHOLD)
            ->orderBy('p.stockQuantity', 'ASC')->setMaxResults(8)->getQuery()->getResult());
        $coverPaths = [];
        $bestSellerIds = array_values(array_filter(array_map(static fn (array $row): ?string => $row['productId'] !== null ? (string) $row['productId'] : null, $bestSellers)));
        if ($bestSellerIds !== []) {
            foreach ($em->getRepository(Product::class)->findBy(['id' => $bestSellerIds]) as $product) {
                $images = $product->getImages()->toArray();
                usort($images, static fn ($a, $b): int => [$b->isCover(), $a->getPosition()] <=> [$a->isCover(), $b->getPosition()]);
                $coverPaths[(string) $product->getId()] = $images !== [] ? $images[0]->getPath() : null;
            }
        }
        $newContacts = (int) $em->getRepository(ContactMessage::class)->count(['status' => 'new']);
        $pendingReviews = (int) $em->getRepository(ProductReview::class)->count(['status' => 'pending']);

        $response = $responses->success([
            'ordersByStatus' => array_map(static fn (array $row): array => ['status' => $row['status'], 'count' => (int) $row['count']], $ordersByStatus),
            'salesByCurrency' => array_map(static fn (array $row): array => ['currency' => $row['currency'], 'totalMinor' => (int) $row['totalMinor'], 'orderCount' => (int) $row['orderCount']], $salesByCurrency),
            'customerCount' => $customers,
            'activeProductCount' => $activeProducts,
            'salesByPeriod' => $salesByPeriod,
            'dailySales' => $dailySales,
            'recentOrders' => $recentOrders,
            'lowStock' => $lowStock,
            'lowStockThreshold' => self::LOW_STOCK_THRESHOLD,
            'refusedNetworks' => array_map(static fn (string $channel): array => ['en' => FeexPayCatalog::label($channel, 'en'), 'fr' => FeexPayCatalog::label($channel, 'fr')], array_keys($commerce->refusedNetworks('-24 hours'))),
            'pending' => ['contacts' => $newContacts, 'reviews' => $pendingReviews],
            'bestSellers' => array_map(static fn (array $row): array => ['productId' => $row['productId'], 'productName' => $row['productName'], 'quantitySold' => (int) $row['quantitySold'], 'imagePath' => $coverPaths[(string) $row['productId']] ?? null], $bestSellers),
        ]);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
