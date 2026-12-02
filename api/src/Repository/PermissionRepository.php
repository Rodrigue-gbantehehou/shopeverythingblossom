<?php

namespace App\Repository;

use App\Entity\Permission;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Permission> */
final class PermissionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Permission::class);
    }

    public function findByModuleAndAction(string $module, string $action): ?Permission
    {
        return $this->findOneBy(['module' => $module, 'action' => $action]);
    }

    /** @return list<Permission> */
    public function findPage(int $page, int $pageSize): array
    {
        return $this->createQueryBuilder('permission')
            ->orderBy('permission.module', 'ASC')
            ->addOrderBy('permission.action', 'ASC')
            ->setFirstResult(($page - 1) * $pageSize)
            ->setMaxResults($pageSize)
            ->getQuery()
            ->getResult();
    }

    public function countAll(): int
    {
        return (int) $this->createQueryBuilder('permission')
            ->select('COUNT(permission.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** @param list<string> $ids @return list<Permission> */
    public function findByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return $this->createQueryBuilder('permission')
            ->andWhere('permission.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->orderBy('permission.module', 'ASC')
            ->addOrderBy('permission.action', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
