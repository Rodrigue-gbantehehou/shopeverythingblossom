<?php

namespace App\Repository;

use App\Entity\ProductImageTranslation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<ProductImageTranslation> */
final class ProductImageTranslationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ProductImageTranslation::class);
    }

    /** @param list<string> $imageIds @param list<string> $locales @return array<string, ProductImageTranslation> */
    public function findForImages(array $imageIds, array $locales): array
    {
        if ($imageIds === []) {
            return [];
        }

        $translations = $this->createQueryBuilder('translation')
            ->innerJoin('translation.image', 'image')->addSelect('image')
            ->andWhere('image.id IN (:imageIds)')
            ->andWhere('translation.locale IN (:locales)')
            ->setParameter('imageIds', $imageIds)
            ->setParameter('locales', $locales)
            ->getQuery()
            ->getResult();

        $indexed = [];
        foreach ($translations as $translation) {
            $indexed[$translation->getImage()->getId() . ':' . $translation->getLocale()] = $translation;
        }

        return $indexed;
    }
}
