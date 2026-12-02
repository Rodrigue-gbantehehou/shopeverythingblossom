<?php

namespace App\Repository;

use App\Entity\ProductVariantMarketPrice;
use App\Entity\SalesMarket;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<ProductVariantMarketPrice> */
final class ProductVariantMarketPriceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ProductVariantMarketPrice::class);
    }

    /** @param list<string> $variantIds @return list<ProductVariantMarketPrice> */
    public function findForVariantsAndMarket(array $variantIds, SalesMarket $market): array
    {
        if ($variantIds === []) {
            return [];
        }

        return $this->createQueryBuilder('price')
            ->innerJoin('price.variant', 'variant')->addSelect('variant')
            ->andWhere('variant.id IN (:variantIds)')
            ->andWhere('price.market = :market')
            ->setParameter('variantIds', $variantIds)
            ->setParameter('market', $market)
            ->getQuery()
            ->getResult();
    }

    /** @return list<ProductVariantMarketPrice> */
    public function findForMarket(SalesMarket $market): array
    {
        return $this->createQueryBuilder('price')
            ->innerJoin('price.variant', 'variant')->addSelect('variant')
            ->innerJoin('variant.product', 'product')->addSelect('product')
            ->andWhere('price.market = :market')
            ->setParameter('market', $market)
            ->orderBy('product.barcode', 'ASC')
            ->addOrderBy('variant.sku', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findForVariantAndMarket(string $variantId, SalesMarket $market): ?ProductVariantMarketPrice
    {
        return $this->createQueryBuilder('price')
            ->innerJoin('price.variant', 'variant')
            ->andWhere('variant.id = :variantId')
            ->andWhere('price.market = :market')
            ->setParameter('variantId', $variantId)
            ->setParameter('market', $market)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
