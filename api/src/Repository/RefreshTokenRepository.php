<?php

namespace App\Repository;

use App\Entity\RefreshToken;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<RefreshToken> */
final class RefreshTokenRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RefreshToken::class);
    }

    public function findByHash(string $hash): ?RefreshToken
    {
        return $this->findOneBy(['tokenHash' => $hash]);
    }

    public function findByHashForUpdate(string $hash): ?RefreshToken
    {
        return $this->createQueryBuilder('refreshToken')
            ->andWhere('refreshToken.tokenHash = :hash')
            ->setParameter('hash', $hash)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();
    }

    public function revokeFamily(string $familyId, \DateTimeImmutable $revokedAt): void
    {
        $this->createQueryBuilder('refreshToken')
            ->update()
            ->set('refreshToken.revokedAt', ':revokedAt')
            ->andWhere('refreshToken.familyId = :familyId')
            ->andWhere('refreshToken.revokedAt IS NULL')
            ->setParameter('revokedAt', $revokedAt)
            ->setParameter('familyId', $familyId)
            ->getQuery()
            ->execute();
    }

    public function revokeAllForUser(User $user, \DateTimeImmutable $revokedAt): void
    {
        $this->createQueryBuilder('refreshToken')
            ->update()
            ->set('refreshToken.revokedAt', ':revokedAt')
            ->andWhere('refreshToken.user = :user')
            ->andWhere('refreshToken.revokedAt IS NULL')
            ->setParameter('revokedAt', $revokedAt)
            ->setParameter('user', $user)
            ->getQuery()
            ->execute();
    }
}
