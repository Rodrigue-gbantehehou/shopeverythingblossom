<?php

namespace App\Controller\Api;

use App\Entity\CampaignBanner;
use App\Entity\CampaignBannerTranslation;
use App\Service\ApiResponseFactory;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/** Public list of the campaign banners shown in the home page hero (active and within their schedule). */
#[Route('/api/v1/banners', name: 'api_v1_banners_')]
final class BannerController
{
    private const MAX_BANNERS = 6;

    #[Route('', name: 'list', methods: ['GET'])]
    #[OA\Get(path: '/api/v1/banners', operationId: 'listActiveBanners', summary: 'List active campaign banners in the requested language', tags: ['Content'], responses: [new OA\Response(response: 200, description: 'Active banners')])]
    public function list(Request $request, EntityManagerInterface $em, ApiResponseFactory $responses): JsonResponse
    {
        $locale = (string) $request->attributes->get('_api_locale', 'en');
        $lang = $request->query->getString('lang');
        if (in_array($lang, ['en', 'fr'], true)) $locale = $lang;
        $now = new \DateTimeImmutable();

        $banners = $em->createQueryBuilder()
            ->select('b')->from(CampaignBanner::class, 'b')
            ->where('b.active = true')
            ->andWhere('b.startsAt IS NULL OR b.startsAt <= :now')
            ->andWhere('b.endsAt IS NULL OR b.endsAt >= :now')
            ->setParameter('now', $now)
            ->orderBy('b.position', 'ASC')
            ->setMaxResults(self::MAX_BANNERS)
            ->getQuery()->getResult();

        $data = [];
        foreach ($banners as $banner) {
            $byLocale = [];
            foreach ($banner->getTranslations() as $translation) $byLocale[$translation->getLocale()] = $translation;
            $translation = $byLocale[$locale] ?? $byLocale['en'] ?? null;
            if (!$translation instanceof CampaignBannerTranslation) continue;
            $data[] = [
                'id' => $banner->getId(),
                'kind' => $banner->getKind(),
                'imagePath' => $banner->getImagePath(),
                'mobileImagePath' => $banner->getMobileImagePath(),
                'heading' => $translation->getHeading(),
                'body' => $translation->getBody(),
                'callToActionLabel' => $translation->getCallToActionLabel(),
                'callToActionReference' => $translation->getCallToActionReference(),
            ];
        }

        $response = $responses->success($data);
        $response->headers->set('Cache-Control', 'public, max-age=60');
        return $response;
    }
}
