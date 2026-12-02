<?php

namespace App\Repository;

use App\Entity\ProductImage;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<ProductImage> */
final class ProductImageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ProductImage::class);
    }

    /** @param list<string> $productIds @return list<ProductImage> */
    public function findForProducts(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        return $this->createQueryBuilder('image')
            ->innerJoin('image.product', 'product')->addSelect('product')
            ->andWhere('product.id IN (:productIds)')
            ->setParameter('productIds', $productIds)
            ->orderBy('image.position', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
