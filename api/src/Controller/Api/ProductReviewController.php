<?php

namespace App\Controller\Api;

use App\Dto\SubmitProductReviewInput;
use App\Entity\Product;
use App\Entity\ProductReview;
use App\Entity\User;
use App\Service\ApiResponseFactory;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/products/{productId}/reviews', name: 'api_v1_product_reviews_')]
final class ProductReviewController
{
    private const MAX_PAGE_SIZE = 100;

    public function __construct(private readonly Security $security)
    {
    }

    #[Route('', name: 'submit', requirements: ['productId' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['POST'])]
    #[OA\Post(
        path: '/api/v1/products/{productId}/reviews',
        operationId: 'submitProductReview',
        summary: 'Submit an authenticated customer review for moderation',
        description: 'New reviews remain pending until approved by an administrator. Submission does not verify a purchase.',
        tags: ['Catalogue'],
        security: [['Bearer' => []]],
        parameters: [new OA\Parameter(name: 'productId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')), new OA\Parameter(name: 'lang', in: 'query', schema: new OA\Schema(type: 'string', enum: ['en', 'fr'], default: 'en'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/SubmitProductReviewInput')),
        responses: [new OA\Response(response: 201, description: 'Review submitted for moderation'), new OA\Response(response: 401, description: 'Authentication required'), new OA\Response(response: 404, description: 'Active product not found'), new OA\Response(response: 422, description: 'Invalid review content or language'), new OA\Response(response: 429, description: 'Too many reviews')],
    )]
    public function submit(
        string $productId,
        #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] SubmitProductReviewInput $input,
        Request $request,
        EntityManagerInterface $em,
        ApiResponseFactory $responses,
        #[Autowire(service: 'limiter.product_review_user')] RateLimiterFactory $limiter,
    ): JsonResponse {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return $this->private($responses->failure([['status' => '401', 'code' => 'authentication_required', 'message' => 'Authentication is required.']], Response::HTTP_UNAUTHORIZED));
        }

        $locale = (string) $request->query->get('lang', 'en');
        if (!in_array($locale, ['en', 'fr'], true)) {
            return $this->private($responses->failure([['status' => '422', 'code' => 'invalid_locale', 'field' => 'lang', 'message' => 'The review language must be en or fr.']], Response::HTTP_UNPROCESSABLE_ENTITY));
        }

        $product = $em->getRepository(Product::class)->find(strtolower($productId));
        if (!$product instanceof Product || !$product->isActive()) {
            return $this->private($responses->failure([['status' => '404', 'code' => 'not_found', 'message' => 'Product not found.']], Response::HTTP_NOT_FOUND));
        }

        $limit = $limiter->create($user->getId())->consume(1);
        if (!$limit->isAccepted()) {
            $response = $this->private($responses->failure([['status' => '429', 'code' => 'rate_limit_exceeded', 'message' => 'Too many reviews. Please try again later.']], Response::HTTP_TOO_MANY_REQUESTS));
            $response->headers->set('Retry-After', (string) max(1, $limit->getRetryAfter()->getTimestamp() - time()));

            return $response;
        }

        $title = $input->title === null ? null : trim($input->title);
        $review = new ProductReview($product, $input->rating, $locale, trim($input->content), $user, $title === '' ? null : $title);
        $em->persist($review);
        $em->flush();

        $response = $responses->success([
            'id' => $review->getId(),
            'productId' => $product->getId(),
            'rating' => $review->getRating(),
            'locale' => $review->getLocale(),
            'title' => $review->getTitle(),
            'content' => $review->getContent(),
            'status' => $review->getStatus(),
            'createdAt' => $review->getCreatedAt()->format(DATE_ATOM),
        ], status: Response::HTTP_CREATED);
        $response->headers->set('Content-Language', $locale);

        return $this->private($response);
    }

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

    private function private(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }
}
