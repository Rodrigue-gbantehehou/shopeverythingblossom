<?php

namespace App\Controller\Api;

use App\Entity\FaqItem;
use App\Entity\FaqTranslation;
use App\Repository\FaqItemRepository;
use App\Repository\FaqTranslationRepository;
use App\Service\ApiResponseFactory;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/faqs', name: 'api_v1_faqs_')]
final class FaqController
{
    private const MAX_PAGE_SIZE = 100;

    #[Route('', name: 'list', methods: ['GET'])]
    #[OA\Get(
        path: '/api/v1/faqs',
        operationId: 'listPublishedFaqs',
        summary: 'List published FAQ entries in the requested language',
        tags: ['Content'],
        parameters: [
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)),
            new OA\Parameter(name: 'size', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 50)),
            new OA\Parameter(name: 'lang', in: 'query', schema: new OA\Schema(type: 'string', enum: ['en', 'fr'])),
        ],
        responses: [new OA\Response(response: 200, description: 'Published FAQ entries and pagination metadata')],
    )]
    public function list(
        Request $request,
        FaqItemRepository $faqs,
        FaqTranslationRepository $translations,
        ApiResponseFactory $responses,
    ): JsonResponse {
        $page = max(1, $request->query->getInt('page', 1));
        $pageSize = min(self::MAX_PAGE_SIZE, max(1, $request->query->getInt('size', 50)));
        $locale = (string) $request->attributes->get('_api_locale', 'en');
        $items = $faqs->findPublishedPage($page, $pageSize);
        $ids = array_map(static fn (FaqItem $item): string => $item->getId(), $items);
        $localized = $translations->findForFaqItems($ids, array_values(array_unique([$locale, 'en'])));

        $data = array_values(array_filter(array_map(static function (FaqItem $item) use ($localized, $locale): ?array {
            $translation = $localized[$item->getId() . ':' . $locale] ?? $localized[$item->getId() . ':en'] ?? null;
            if (!$translation instanceof FaqTranslation) return null;
            return [
                'id' => $item->getId(),
                'position' => $item->getPosition(),
                'question' => $translation->getQuestion(),
                'answer' => $translation->getAnswer(),
                'contentLocale' => $translation->getLocale(),
            ];
        }, $items)));

        $total = $faqs->countPublished();
        $response = $responses->success($data, ['pagination' => [
            'page' => $page,
            'size' => $pageSize,
            'totalItems' => $total,
            'totalPages' => (int) ceil($total / $pageSize),
        ]]);
        $response->headers->set('Cache-Control', 'public, max-age=300, s-maxage=300');
        return $response;
    }
}
