<?php

namespace App\Repository;

use App\Entity\Product;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Product> */
final class ProductRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Product::class);
    }

    /** @return list<Product> */
    public function findActivePage(int $page, int $pageSize): array
    {
        return $this->createQueryBuilder('product')
            ->andWhere('product.active = :active')
            ->setParameter('active', true)
            ->orderBy('product.createdAt', 'DESC')
            ->addOrderBy('product.id', 'ASC')
            ->setFirstResult(($page - 1) * $pageSize)
            ->setMaxResults($pageSize)
            ->getQuery()
            ->getResult();
    }

    public function countActive(): int
    {
        return (int) $this->createQueryBuilder('product')
            ->select('COUNT(product.id)')
            ->andWhere('product.active = :active')
            ->setParameter('active', true)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function findActiveById(string $id): ?Product
    {
        return $this->findOneBy(['id' => $id, 'active' => true]);
    }

    /** @return list<Product> */
    public function findAdminPage(int $page, int $pageSize): array
    {
        return $this->createQueryBuilder('product')
            ->orderBy('product.updatedAt', 'DESC')
            ->addOrderBy('product.id', 'ASC')
            ->setFirstResult(($page - 1) * $pageSize)
            ->setMaxResults($pageSize)
            ->getQuery()
            ->getResult();
    }

    public function countAll(): int
    {
        return (int) $this->createQueryBuilder('product')
            ->select('COUNT(product.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function findBySlug(string $slug): ?Product
    {
        return $this->findOneBy(['slug' => $slug]);
    }

    public function findForAdministration(string $id): ?Product
    {
        return $this->find($id);
    }
}
