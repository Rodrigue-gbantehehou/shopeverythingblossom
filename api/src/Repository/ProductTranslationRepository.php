<?php

namespace App\Repository;

use App\Entity\ProductTranslation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<ProductTranslation> */
final class ProductTranslationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ProductTranslation::class);
    }

    /** @param list<string> $productIds @param list<string> $locales @return array<string, ProductTranslation> */
    public function findForProducts(array $productIds, array $locales): array
    {
        if ($productIds === []) {
            return [];
        }

        $translations = $this->createQueryBuilder('translation')
            ->innerJoin('translation.product', 'product')
            ->addSelect('product')
            ->andWhere('product.id IN (:productIds)')
            ->andWhere('translation.locale IN (:locales)')
            ->setParameter('productIds', $productIds)
            ->setParameter('locales', $locales)
            ->getQuery()
            ->getResult();

        $indexed = [];
        foreach ($translations as $translation) {
            $indexed[(string) $translation->getProduct()->getId() . ':' . $translation->getLocale()] = $translation;
        }

        return $indexed;
    }
}
