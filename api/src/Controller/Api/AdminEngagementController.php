<?php

namespace App\Controller\Api;

use App\Entity\ContactMessage;
use App\Entity\NewsletterSubscriber;
use App\Entity\ProductReview;
use App\Service\ApiResponseFactory;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin', name: 'api_v1_admin_engagement_')]
final class AdminEngagementController
{
    #[Route('/newsletter/subscribers', name: 'newsletter_subscribers', methods: ['GET'])]
    #[IsGranted('permission.newsletter.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(path: '/api/v1/admin/newsletter/subscribers', operationId: 'listAdminNewsletterSubscribers', summary: 'List newsletter consent records without unsubscribe secrets', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)), new OA\Parameter(name: 'size', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 50))], responses: [new OA\Response(response: 200, description: 'Paginated newsletter records')])]
    public function newsletter(Request $request, EntityManagerInterface $em, ApiResponseFactory $responses): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $size = min(100, max(1, $request->query->getInt('size', 50)));
        $repo = $em->getRepository(NewsletterSubscriber::class);
        $items = $repo->findBy([], ['consentAt' => 'DESC'], $size, ($page - 1) * $size);
        $total = $repo->count([]);
        $data = array_map(static fn (NewsletterSubscriber $s): array => [
            'id' => $s->getId(), 'email' => $s->getEmail(), 'locale' => $s->getLocale(),
            'consentAt' => $s->getConsentAt()->format(DATE_ATOM),
            'confirmedAt' => $s->getConfirmedAt()?->format(DATE_ATOM),
            'unsubscribedAt' => $s->getUnsubscribedAt()?->format(DATE_ATOM),
        ], $items);

        return $this->private($responses->success($data, ['pagination' => $this->pagination($page, $size, $total)]));
    }

    #[Route('/contact-messages', name: 'contact_messages', methods: ['GET'])]
    #[IsGranted('permission.contact.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(path: '/api/v1/admin/contact-messages', operationId: 'listAdminContactMessages', summary: 'List submitted contact messages', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)), new OA\Parameter(name: 'size', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 50))], responses: [new OA\Response(response: 200, description: 'Paginated contact messages')])]
    public function contacts(Request $request, EntityManagerInterface $em, ApiResponseFactory $responses): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $size = min(100, max(1, $request->query->getInt('size', 50)));
        $repo = $em->getRepository(ContactMessage::class);
        $items = $repo->findBy([], ['createdAt' => 'DESC'], $size, ($page - 1) * $size);
        $total = $repo->count([]);
        $data = array_map($this->contactData(...), $items);

        return $this->private($responses->success($data, ['pagination' => $this->pagination($page, $size, $total)]));
    }

    #[Route('/contact-messages/{id}', name: 'contact_message', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['GET'])]
    #[IsGranted('permission.contact.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(path: '/api/v1/admin/contact-messages/{id}', operationId: 'getAdminContactMessage', summary: 'Get one contact message', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))], responses: [new OA\Response(response: 200, description: 'Record'), new OA\Response(response: 404, description: 'Not found')])]
    public function contact(string $id, EntityManagerInterface $em, ApiResponseFactory $responses): JsonResponse
    {
        $record = $em->find(ContactMessage::class, strtolower($id));
        return $record instanceof ContactMessage ? $this->private($responses->success($this->contactData($record))) : $this->failure($responses, 404, 'not_found');
    }

    #[Route('/contact-messages/{id}', name: 'contact_message_status', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['PUT'])]
    #[IsGranted('permission.contact.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Put(path: '/api/v1/admin/contact-messages/{id}', operationId: 'updateAdminContactMessageStatus', summary: 'Mark a contact message as new, read or closed', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(type: 'object', required: ['status'], properties: [new OA\Property(property: 'status', type: 'string', enum: ['new', 'read', 'closed'])])), responses: [new OA\Response(response: 200, description: 'Message status updated'), new OA\Response(response: 404, description: 'Message not found'), new OA\Response(response: 422, description: 'Invalid status')])]
    public function updateContactStatus(string $id, Request $request, EntityManagerInterface $em, ApiResponseFactory $responses): JsonResponse
    {
        $message = $em->find(ContactMessage::class, strtolower($id));
        if (!$message instanceof ContactMessage) return $this->failure($responses, 404, 'not_found');
        $data = json_decode($request->getContent(), true);
        $status = is_array($data) ? ($data['status'] ?? null) : null;
        if (!in_array($status, ['new', 'read', 'closed'], true)) return $this->failure($responses, 422, 'invalid_contact_status');
        $message->setStatus($status);
        $em->flush();
        return $this->private($responses->success(['id' => $message->getId(), 'status' => $message->getStatus()]));
    }

    #[Route('/reviews', name: 'reviews', methods: ['GET'])]
    #[IsGranted('permission.reviews.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(path: '/api/v1/admin/reviews', operationId: 'listAdminReviews', summary: 'List submitted product reviews', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)), new OA\Parameter(name: 'size', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 50))], responses: [new OA\Response(response: 200, description: 'Paginated reviews')])]
    public function reviews(Request $request, EntityManagerInterface $em, ApiResponseFactory $responses): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $size = min(100, max(1, $request->query->getInt('size', 50)));
        $repo = $em->getRepository(ProductReview::class);
        $items = $repo->findBy([], ['createdAt' => 'DESC'], $size, ($page - 1) * $size);
        $total = $repo->count([]);
        $data = array_map($this->reviewData(...), $items);

        return $this->private($responses->success($data, ['pagination' => $this->pagination($page, $size, $total)]));
    }

    #[Route('/reviews/{id}', name: 'review', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['GET'])]
    #[IsGranted('permission.reviews.read', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Get(path: '/api/v1/admin/reviews/{id}', operationId: 'getAdminReview', summary: 'Get one product review with its full text', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))], responses: [new OA\Response(response: 200, description: 'Record'), new OA\Response(response: 404, description: 'Not found')])]
    public function review(string $id, EntityManagerInterface $em, ApiResponseFactory $responses): JsonResponse
    {
        $record = $em->find(ProductReview::class, strtolower($id));
        return $record instanceof ProductReview ? $this->private($responses->success($this->reviewData($record))) : $this->failure($responses, 404, 'not_found');
    }

    #[Route('/reviews/{id}', name: 'review_status', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['PUT'])]
    #[IsGranted('permission.reviews.manage', statusCode: Response::HTTP_FORBIDDEN)]
    #[OA\Put(path: '/api/v1/admin/reviews/{id}', operationId: 'moderateAdminReview', summary: 'Approve, reject or return a review to pending moderation', tags: ['Administration'], security: [['Bearer' => []]], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(type: 'object', required: ['status'], properties: [new OA\Property(property: 'status', type: 'string', enum: ['pending', 'approved', 'rejected'])])), responses: [new OA\Response(response: 200, description: 'Review status updated'), new OA\Response(response: 404, description: 'Review not found'), new OA\Response(response: 422, description: 'Invalid status')])]
    public function moderateReview(string $id, Request $request, EntityManagerInterface $em, ApiResponseFactory $responses): JsonResponse
    {
        $review = $em->find(ProductReview::class, strtolower($id));
        if (!$review instanceof ProductReview) return $this->failure($responses, 404, 'not_found');
        $data = json_decode($request->getContent(), true);
        $status = is_array($data) ? ($data['status'] ?? null) : null;
        if (!in_array($status, ['pending', 'approved', 'rejected'], true)) return $this->failure($responses, 422, 'invalid_review_status');
        $review->setStatus($status);
        $em->flush();
        return $this->private($responses->success(['id' => $review->getId(), 'status' => $review->getStatus()]));
    }

    /** @return array<string, mixed> */
    private function contactData(ContactMessage $m): array
    {
        return [
            'id' => $m->getId(), 'name' => $m->getName(), 'email' => $m->getEmail(),
            'subject' => $m->getSubject(), 'message' => $m->getMessage(), 'locale' => $m->getLocale(),
            'status' => $m->getStatus(), 'createdAt' => $m->getCreatedAt()->format(DATE_ATOM),
        ];
    }

    /** @return array<string, mixed> */
    private function reviewData(ProductReview $review): array
    {
        $names = [];
        foreach ($review->getProduct()->getTranslations() as $translation) $names[$translation->getLocale()] = $translation->getName();

        return [
            'id' => $review->getId(), 'productId' => $review->getProduct()->getId(), 'productNames' => (object) $names,
            'authorId' => $review->getAuthor()?->getId(), 'rating' => $review->getRating(),
            'locale' => $review->getLocale(), 'title' => $review->getTitle(),
            'content' => $review->getContent(), 'status' => $review->getStatus(),
            'createdAt' => $review->getCreatedAt()->format(DATE_ATOM),
        ];
    }

    /** @return array{page:int,size:int,totalItems:int,totalPages:int} */
    private function pagination(int $page, int $size, int $total): array
    {
        return ['page' => $page, 'size' => $size, 'totalItems' => $total, 'totalPages' => (int) ceil($total / $size)];
    }

    private function private(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }

    private function failure(ApiResponseFactory $responses, int $status, string $code): JsonResponse
    {
        return $this->private($responses->failure([['status' => (string) $status, 'code' => $code, 'message' => 'The moderation request could not be processed.']], $status));
    }
}
