<?php

namespace App\Repository;

use App\Entity\CmsPage;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<CmsPage> */
final class CmsPageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CmsPage::class);
    }

    /** @return list<CmsPage> */
    public function findAdminPage(int $page, int $pageSize): array
    {
        return $this->createQueryBuilder('page')
            ->orderBy('page.key', 'ASC')
            ->addOrderBy('page.id', 'ASC')
            ->setFirstResult(($page - 1) * $pageSize)
            ->setMaxResults($pageSize)
            ->getQuery()
            ->getResult();
    }

    public function countAll(): int
    {
        return (int) $this->createQueryBuilder('page')
            ->select('COUNT(page.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }
}
