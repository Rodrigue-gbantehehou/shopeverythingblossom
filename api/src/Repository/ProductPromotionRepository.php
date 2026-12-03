<?php

namespace App\Repository;

use App\Entity\ProductPromotion;
use App\Entity\ProductVariant;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<ProductPromotion> */
final class ProductPromotionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry) { parent::__construct($registry, ProductPromotion::class); }

    /** @param list<string> $variantIds @return array<string, ProductPromotion> */
    public function findActiveForVariantIds(array $variantIds, \DateTimeImmutable $now): array
    {
        if ($variantIds === []) return [];
        $rows = $this->createQueryBuilder('promotion')
            ->innerJoin('promotion.variant', 'variant')->addSelect('variant')
            ->andWhere('variant.id IN (:variantIds)')->setParameter('variantIds', $variantIds)
            ->andWhere('promotion.active = true')->andWhere('promotion.startsAt <= :now')->andWhere('promotion.endsAt > :now')
            ->setParameter('now', $now)->getQuery()->getResult();
        $indexed = [];
        foreach ($rows as $promotion) $indexed[$promotion->getVariant()->getId()] = $promotion;
        return $indexed;
    }

    public function hasOverlap(ProductVariant $variant, \DateTimeImmutable $startsAt, \DateTimeImmutable $endsAt, ?string $excludeId = null): bool
    {
        $query = $this->createQueryBuilder('promotion')->select('COUNT(promotion.id)')
            ->andWhere('promotion.variant = :variant')->setParameter('variant', $variant)
            ->andWhere('promotion.active = true')->andWhere('promotion.startsAt < :endsAt')->andWhere('promotion.endsAt > :startsAt')
            ->setParameter('startsAt', $startsAt)->setParameter('endsAt', $endsAt);
        if ($excludeId !== null) $query->andWhere('promotion.id != :excludeId')->setParameter('excludeId', $excludeId);
        return (int) $query->getQuery()->getSingleScalarResult() > 0;
    }

    /** @return list<ProductPromotion> */
    public function findAdminPage(int $page, int $size): array
    {
        return $this->createQueryBuilder('promotion')->orderBy('promotion.startsAt', 'DESC')->addOrderBy('promotion.id', 'ASC')->setFirstResult(($page - 1) * $size)->setMaxResults($size)->getQuery()->getResult();
    }

    public function countAll(): int { return (int) $this->createQueryBuilder('promotion')->select('COUNT(promotion.id)')->getQuery()->getSingleScalarResult(); }
}
