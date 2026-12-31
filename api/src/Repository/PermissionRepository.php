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

    /** @return list<string> */
    public function findActiveCodes(): array
    {
        return array_map(static fn (Permission $permission): string => $permission->getCode(), $this->findBy(['active' => true]));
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
}
