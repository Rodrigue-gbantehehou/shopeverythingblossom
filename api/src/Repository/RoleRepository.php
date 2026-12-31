<?php

namespace App\Repository;

use App\Entity\Role;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Role> */
final class RoleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Role::class);
    }

    /** @return list<Role> */
    public function findPage(int $page, int $pageSize): array
    {
        return $this->createQueryBuilder('role')
            ->orderBy('role.name', 'ASC')
            ->addOrderBy('role.id', 'ASC')
            ->setFirstResult(($page - 1) * $pageSize)
            ->setMaxResults($pageSize)
            ->getQuery()
            ->getResult();
    }

    public function countAll(): int
    {
        return (int) $this->createQueryBuilder('role')
            ->select('COUNT(role.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** @param list<string> $ids @return list<Role> */
    public function findByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return $this->createQueryBuilder('role')
            ->andWhere('role.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->orderBy('role.code', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** @param list<string> $ids @return array<string, int> */
    public function countMembers(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = $this->createQueryBuilder('role')
            ->select('role.id AS id, COUNT(account.id) AS members')
            ->innerJoin('role.users', 'account')
            ->andWhere('role.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->groupBy('role.id')
            ->getQuery()
            ->getScalarResult();

        return array_map(intval(...), array_column($rows, 'members', 'id'));
    }

    /** Load the permissions for one already paginated set of roles. @param list<string> $ids */
    public function loadPermissionsForRoles(array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $this->createQueryBuilder('role')
            ->leftJoin('role.permissions', 'permission')->addSelect('permission')
            ->andWhere('role.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();
    }
}
