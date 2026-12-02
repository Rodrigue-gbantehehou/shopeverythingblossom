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
