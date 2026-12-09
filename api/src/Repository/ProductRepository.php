<?php

namespace App\Repository;

use App\Entity\Product;
use App\Entity\ProductVariant;
use App\Entity\ProductVariantMarketPrice;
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
    public function findActivePage(int $page, int $pageSize, string $locale = 'en', array $filters = [], ?string $marketId = null): array
    {
        return $this->activeFilteredQuery($locale, $filters, $marketId)
            ->orderBy('product.createdAt', 'DESC')
            ->addOrderBy('product.id', 'ASC')
            ->setFirstResult(($page - 1) * $pageSize)
            ->setMaxResults($pageSize)
            ->getQuery()
            ->getResult();
    }

    public function countActive(array $filters = [], string $locale = 'en', ?string $marketId = null): int
    {
        return (int) $this->activeFilteredQuery($locale, $filters, $marketId)
            ->select('COUNT(DISTINCT product.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** @return list<string> */
    public function findActiveBrands(): array
    {
        return array_map(static fn (array $row): string => $row['brand'], $this->createQueryBuilder('product')
            ->select('DISTINCT product.brand AS brand')
            ->andWhere('product.active = true')
            ->andWhere('product.brand IS NOT NULL')
            ->andWhere('product.brand <> :empty')
            ->setParameter('empty', '')
            ->orderBy('brand', 'ASC')
            ->getQuery()->getArrayResult());
    }

    /** @param array{q?: string, category?: string, brand?: string, inStock?: bool} $filters */
    private function activeFilteredQuery(string $locale, array $filters, ?string $marketId): \Doctrine\ORM\QueryBuilder
    {
        $query = $this->createQueryBuilder('product')
            ->distinct()
            ->andWhere('product.active = :active')
            ->setParameter('active', true);

        if (($filters['q'] ?? '') !== '') {
            $query->leftJoin('product.translations', 'searchTranslation', 'WITH', 'searchTranslation.locale IN (:searchLocales)')
                ->andWhere('(LOWER(searchTranslation.name) LIKE :searchTerm OR LOWER(product.brand) LIKE :searchTerm OR LOWER(product.slug) LIKE :searchTerm OR LOWER(product.barcode) LIKE :searchTerm)')
                ->setParameter('searchLocales', array_values(array_unique([$locale, 'en'])))
                ->setParameter('searchTerm', '%' . mb_strtolower($filters['q']) . '%');
        }
        if (($filters['category'] ?? '') !== '') {
            $categoryIds = $this->descendantCategoryIds($filters['category']);
            if ($categoryIds === []) {
                $query->andWhere('1 = 0');
            } else {
                $query->innerJoin('product.categories', 'filterCategory')
                    ->andWhere('filterCategory.id IN (:categoryIds)')
                    ->setParameter('categoryIds', $categoryIds);
            }
        }
        if (($filters['brand'] ?? '') !== '') {
            $query->andWhere('LOWER(product.brand) = :brand')
                ->setParameter('brand', mb_strtolower($filters['brand']));
        }
        if (isset($filters['inStock'])) {
            $stockQuery = $this->getEntityManager()->createQueryBuilder()
                ->select('stockVariant.id')
                ->from(ProductVariant::class, 'stockVariant')
                ->innerJoin('stockVariant.product', 'stockProduct')
                ->innerJoin('stockVariant.inventory', 'stock')
                ->andWhere('stockProduct.id = product.id')
                ->andWhere('stockVariant.active = true')
                ->andWhere('stock.onHand > stock.reserved');
            $expression = sprintf('%s(%s)', $filters['inStock'] ? 'EXISTS' : 'NOT EXISTS', $stockQuery->getDQL());
            $query->andWhere($expression);
        }
        if ($marketId !== null) {
            $query->innerJoin('product.variants', 'marketVariant', 'WITH', 'marketVariant.active = true')
                ->innerJoin(ProductVariantMarketPrice::class, 'marketPrice', 'WITH', 'marketPrice.variant = marketVariant AND marketPrice.market = :marketId')
                ->setParameter('marketId', $marketId);
        }

        return $query;
    }

    /** @return list<string> */
    private function descendantCategoryIds(string $categoryId): array
    {
        $rows = $this->getEntityManager()->getConnection()->executeQuery(
            'WITH RECURSIVE category_tree (id) AS (
                SELECT id FROM category WHERE id = :categoryId AND active = 1
                UNION ALL
                SELECT child.id FROM category child
                INNER JOIN category_tree parent ON child.parent_id = parent.id
                WHERE child.active = 1
            )
            SELECT id FROM category_tree',
            ['categoryId' => $categoryId],
        )->fetchFirstColumn();

        return array_map('strval', $rows);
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

    public function findByBarcode(string $barcode): ?Product
    {
        return $this->findOneBy(['barcode' => $barcode]);
    }

    public function findForAdministration(string $id): ?Product
    {
        return $this->find($id);
    }
}
