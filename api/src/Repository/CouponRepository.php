<?php

namespace App\Repository;

use App\Entity\Coupon;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Coupon> */
final class CouponRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry) { parent::__construct($registry, Coupon::class); }

    /** @return list<Coupon> */
    public function findAdminPage(int $page, int $size): array
    {
        return $this->createQueryBuilder('coupon')->orderBy('coupon.code', 'ASC')->setFirstResult(($page - 1) * $size)->setMaxResults($size)->getQuery()->getResult();
    }

    public function countAll(): int { return (int) $this->createQueryBuilder('coupon')->select('COUNT(coupon.id)')->getQuery()->getSingleScalarResult(); }
    public function findByCode(string $code): ?Coupon { return $this->findOneBy(['code' => strtoupper(trim($code))]); }
}
