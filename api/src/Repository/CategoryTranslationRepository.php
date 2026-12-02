<?php

namespace App\Repository;

use App\Entity\CategoryTranslation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<CategoryTranslation> */
final class CategoryTranslationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CategoryTranslation::class);
    }

    /** @param list<string> $categoryIds @param list<string> $locales @return array<string, CategoryTranslation> */
    public function findForCategories(array $categoryIds, array $locales): array
    {
        if ($categoryIds === []) {
            return [];
        }

        $translations = $this->createQueryBuilder('translation')
            ->innerJoin('translation.category', 'category')->addSelect('category')
            ->andWhere('category.id IN (:categoryIds)')
            ->andWhere('translation.locale IN (:locales)')
            ->setParameter('categoryIds', $categoryIds)
            ->setParameter('locales', $locales)
            ->getQuery()
            ->getResult();

        $indexed = [];
        foreach ($translations as $translation) {
            $indexed[$translation->getCategory()->getId() . ':' . $translation->getLocale()] = $translation;
        }

        return $indexed;
    }
}
