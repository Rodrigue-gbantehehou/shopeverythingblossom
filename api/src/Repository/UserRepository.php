<?php

namespace App\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<User> */
final class UserRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    public function findWithRolesById(string $id): ?User
    {
        return $this->createQueryBuilder('user')
            ->leftJoin('user.assignedRoles', 'role')->addSelect('role')
            ->andWhere('user.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findWithRolesByEmail(string $email): ?User
    {
        return $this->createQueryBuilder('user')
            ->leftJoin('user.assignedRoles', 'role')->addSelect('role')
            ->andWhere('user.email = :email')
            ->setParameter('email', mb_strtolower(trim($email)))
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** @return list<User> Members of one role, with all their roles. */
    public function findByRole(string $roleId): array
    {
        return $this->createQueryBuilder('user')
            ->innerJoin('user.assignedRoles', 'wantedRole', 'WITH', 'wantedRole.id = :role')
            ->leftJoin('user.assignedRoles', 'role')->addSelect('role')
            ->setParameter('role', $roleId)
            ->orderBy('user.email', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** @param list<string> $codes Active accounts whose active roles give all these permissions together. */
    public function countActiveWithPermissions(array $codes): int
    {
        return count($this->createQueryBuilder('user')
            ->select('user.id')
            ->innerJoin('user.assignedRoles', 'role')
            ->innerJoin('role.permissions', 'permission')
            ->andWhere('user.active = true AND role.active = true AND permission.active = true')
            ->andWhere("CONCAT(permission.module, '.', permission.action) IN (:codes)")
            ->setParameter('codes', $codes)
            ->groupBy('user.id')
            ->having('COUNT(DISTINCT permission.id) = :expected')
            ->setParameter('expected', count($codes))
            ->getQuery()
            ->getScalarResult());
    }

    /** @return list<User> */
    public function findTeamPage(int $page, int $pageSize): array
    {
        $ids = $this->createQueryBuilder('user')
            ->innerJoin('user.assignedRoles', 'assignedRole')
            ->select('DISTINCT user.id AS id, user.email AS email')
            ->orderBy('user.email', 'ASC')
            ->setFirstResult(($page - 1) * $pageSize)
            ->setMaxResults($pageSize)
            ->getQuery()
            ->getScalarResult();
        $ids = array_column($ids, 'id');
        if ($ids === []) {
            return [];
        }

        return $this->createQueryBuilder('user')
            ->leftJoin('user.assignedRoles', 'role')->addSelect('role')
            ->andWhere('user.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->orderBy('user.email', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function countTeamMembers(): int
    {
        return (int) $this->createQueryBuilder('user')
            ->select('COUNT(DISTINCT user.id)')
            ->innerJoin('user.assignedRoles', 'assignedRole')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function findByPasswordResetTokenHashForUpdate(string $tokenHash): ?User
    {
        return $this->createQueryBuilder('user')
            ->andWhere('user.passwordResetTokenHash = :tokenHash')
            ->setParameter('tokenHash', $tokenHash)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();
    }

    public function findByEmailVerificationTokenHashForUpdate(string $tokenHash): ?User
    {
        return $this->createQueryBuilder('user')
            ->andWhere('user.emailVerificationTokenHash = :tokenHash')
            ->setParameter('tokenHash', $tokenHash)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();
    }
}
