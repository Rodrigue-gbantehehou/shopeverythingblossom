<?php

namespace App\Repository;

use App\Entity\ProductVariant;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<ProductVariant> */
final class ProductVariantRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ProductVariant::class);
    }

    /** @param list<string> $productIds @return list<ProductVariant> */
    public function findActiveForProducts(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        return $this->createQueryBuilder('variant')
            ->innerJoin('variant.product', 'product')->addSelect('product')
            ->leftJoin('variant.inventory', 'inventory')->addSelect('inventory')
            ->andWhere('product.id IN (:productIds)')
            ->andWhere('product.active = true')
            ->andWhere('variant.active = true')
            ->orderBy('variant.sku', 'ASC')
            ->setParameter('productIds', $productIds)
            ->getQuery()
            ->getResult();
    }

    public function findActiveById(string $id): ?ProductVariant
    {
        return $this->createQueryBuilder('variant')
            ->innerJoin('variant.product', 'product')->addSelect('product')
            ->leftJoin('variant.inventory', 'inventory')->addSelect('inventory')
            ->andWhere('variant.id = :id')
            ->andWhere('variant.active = true')
            ->andWhere('product.active = true')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findBySku(string $sku): ?ProductVariant
    {
        return $this->findOneBy(['sku' => $sku]);
    }

    /** @return list<ProductVariant> */
    public function findActiveForStockTemplate(): array
    {
        return $this->createQueryBuilder('variant')
            ->innerJoin('variant.product', 'product')->addSelect('product')
            ->leftJoin('variant.inventory', 'inventory')->addSelect('inventory')
            ->andWhere('variant.active = true')
            ->andWhere('product.active = true')
            ->orderBy('variant.sku', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findForAdministration(string $id): ?ProductVariant
    {
        return $this->createQueryBuilder('variant')
            ->leftJoin('variant.inventory', 'inventory')->addSelect('inventory')
            ->innerJoin('variant.product', 'product')->addSelect('product')
            ->andWhere('variant.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
