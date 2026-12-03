<?php

namespace App\Controller\Api;

use App\Entity\Product;
use App\Entity\ProductReview;
use App\Service\ApiResponseFactory;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/products/{productId}/reviews', name: 'api_v1_product_reviews_')]
final class ProductReviewController
{
    private const MAX_PAGE_SIZE = 100;

    #[Route('', name: 'list_approved', requirements: ['productId' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['GET'])]
    #[OA\Get(
        path: '/api/v1/products/{productId}/reviews',
        operationId: 'listApprovedProductReviews',
        summary: 'List approved product reviews without author identity',
        tags: ['Catalogue'],
        parameters: [
            new OA\Parameter(name: 'productId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)),
            new OA\Parameter(name: 'size', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 20)),
        ],
        responses: [new OA\Response(response: 200, description: 'Approved reviews and pagination metadata'), new OA\Response(response: 404, description: 'Active product not found')],
    )]
    public function list(string $productId, Request $request, EntityManagerInterface $em, ApiResponseFactory $responses): JsonResponse
    {
        $product = $em->getRepository(Product::class)->find(strtolower($productId));
        if (!$product instanceof Product || !$product->isActive()) {
            return $responses->failure([['status' => '404', 'code' => 'not_found', 'message' => 'Product not found.']], Response::HTTP_NOT_FOUND);
        }

        $page = max(1, $request->query->getInt('page', 1));
        $size = min(self::MAX_PAGE_SIZE, max(1, $request->query->getInt('size', 20)));
        $repository = $em->getRepository(ProductReview::class);
        $query = $repository->createQueryBuilder('review')
            ->andWhere('review.product = :product')
            ->andWhere('review.status = :status')
            ->setParameter('product', $product)
            ->setParameter('status', 'approved');
        $total = (int) (clone $query)->select('COUNT(review.id)')->getQuery()->getSingleScalarResult();
        $reviews = $query
            ->orderBy('review.createdAt', 'DESC')
            ->addOrderBy('review.id', 'ASC')
            ->setFirstResult(($page - 1) * $size)
            ->setMaxResults($size)
            ->getQuery()
            ->getResult();

        $data = array_map(fn (ProductReview $review): array => [
            'id' => $review->getId(),
            'productId' => $product->getId(),
            'rating' => $review->getRating(),
            'locale' => $review->getLocale(),
            'title' => $review->getTitle(),
            'content' => $review->getContent(),
            'createdAt' => $review->getCreatedAt()->format(DATE_ATOM),
        ], $reviews);

        $response = $responses->success($data, ['pagination' => [
            'page' => $page,
            'size' => $size,
            'totalItems' => $total,
            'totalPages' => (int) ceil($total / $size),
        ]]);
        $response->headers->set('Cache-Control', 'public, max-age=60, s-maxage=60');

        return $response;
    }
}
