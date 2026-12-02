<?php

namespace App\Repository;

use App\Entity\Category;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Category> */
final class CategoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Category::class);
    }

    /** @return list<Category> */
    public function findActivePage(int $page, int $pageSize): array
    {
        return $this->createQueryBuilder('category')
            ->leftJoin('category.parent', 'parent')->addSelect('parent')
            ->andWhere('category.active = :active')
            ->setParameter('active', true)
            ->orderBy('category.slug', 'ASC')
            ->addOrderBy('category.id', 'ASC')
            ->setFirstResult(($page - 1) * $pageSize)
            ->setMaxResults($pageSize)
            ->getQuery()
            ->getResult();
    }

    public function countActive(): int
    {
        return (int) $this->createQueryBuilder('category')
            ->select('COUNT(category.id)')
            ->andWhere('category.active = :active')
            ->setParameter('active', true)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** @return list<Category> */
    public function findAdminPage(int $page, int $pageSize): array
    {
        return $this->createQueryBuilder('category')
            ->leftJoin('category.parent', 'parent')->addSelect('parent')
            ->orderBy('category.slug', 'ASC')
            ->addOrderBy('category.id', 'ASC')
            ->setFirstResult(($page - 1) * $pageSize)
            ->setMaxResults($pageSize)
            ->getQuery()
            ->getResult();
    }

    public function countAll(): int
    {
        return (int) $this->createQueryBuilder('category')
            ->select('COUNT(category.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function findBySlug(string $slug): ?Category
    {
        return $this->findOneBy(['slug' => $slug]);
    }

    public function findWithTranslations(string $id): ?Category
    {
        return $this->createQueryBuilder('category')
            ->leftJoin('category.translations', 'translation')->addSelect('translation')
            ->leftJoin('category.parent', 'parent')->addSelect('parent')
            ->andWhere('category.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** @param list<string> $ids @return list<Category> */
    public function findActiveByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return $this->createQueryBuilder('category')
            ->andWhere('category.id IN (:ids)')
            ->andWhere('category.active = true')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();
    }

    /** @param list<string> $productIds @return list<Category> */
    public function findForProducts(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        return $this->createQueryBuilder('category')
            ->innerJoin('category.products', 'product')->addSelect('product')
            ->andWhere('product.id IN (:productIds)')
            ->andWhere('category.active = true')
            ->setParameter('productIds', $productIds)
            ->orderBy('category.slug', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
