<?php

namespace App\Repository;

use App\Entity\FaqItem;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<FaqItem> */
final class FaqItemRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FaqItem::class);
    }

    /** @return list<FaqItem> */
    public function findPublishedPage(int $page, int $pageSize): array
    {
        return $this->createQueryBuilder('faq')
            ->andWhere('faq.published = true')
            ->orderBy('faq.position', 'ASC')
            ->addOrderBy('faq.id', 'ASC')
            ->setFirstResult(($page - 1) * $pageSize)
            ->setMaxResults($pageSize)
            ->getQuery()
            ->getResult();
    }

    public function countPublished(): int
    {
        return (int) $this->createQueryBuilder('faq')
            ->select('COUNT(faq.id)')
            ->andWhere('faq.published = true')
            ->getQuery()
            ->getSingleScalarResult();
    }
}
