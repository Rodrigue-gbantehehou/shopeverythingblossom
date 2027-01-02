<?php

namespace App\Controller\Api;

use App\Entity\CmsPage;
use App\Service\ApiResponseFactory;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/content/pages', name: 'api_v1_public_content_pages_')]
final class PublicContentController
{
    #[Route('/{key}', requirements: ['key' => '[a-z0-9][a-z0-9_-]{0,99}'], methods: ['GET'])]
    #[OA\Get(path: '/api/v1/content/pages/{key}', operationId: 'getPublishedContentPage', summary: 'Read a published localized CMS page', tags: ['Content'], parameters: [new OA\Parameter(name: 'key', in: 'path', required: true, schema: new OA\Schema(type: 'string'))], responses: [new OA\Response(response: 200, description: 'Published CMS page'), new OA\Response(response: 404, description: 'Page not found or unpublished')])]
    public function __invoke(string $key, Request $request, EntityManagerInterface $em, ApiResponseFactory $responses): JsonResponse
    {
        $page = $em->getRepository(CmsPage::class)->findOneBy(['key' => $key, 'published' => true]);
        if (!$page) {
            return $responses->failure([['status' => '404', 'code' => 'not_found', 'message' => 'Page not found.']], 404);
        }

        $locale = (string) $request->attributes->get('_api_locale', 'en');
        $translation = null;
        foreach ($page->getTranslations() as $candidate) {
            if ($candidate->getLocale() === $locale) $translation = $candidate;
            if ($candidate->getLocale() === 'en' && $translation === null) $translation = $candidate;
        }

        if (!$translation) return $responses->failure([['status' => '404', 'code' => 'not_found', 'message' => 'Page not found.']], 404);
        $response = $responses->success([
            'key' => $page->getKey(), 'locale' => $translation->getLocale(), 'title' => $translation->getTitle(),
            'body' => $translation->getBody(), 'seoTitle' => $translation->getSeoTitle(), 'seoDescription' => $translation->getSeoDescription(),
            'updatedAt' => $page->getPublishedAt()?->format(\DATE_ATOM),
        ]);
        $response->headers->set('Cache-Control', 'public, max-age=300, s-maxage=300');
        return $response;
    }
}
