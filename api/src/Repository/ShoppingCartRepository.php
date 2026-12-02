<?php

namespace App\Repository;

use App\Entity\ShoppingCart;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<ShoppingCart> */
final class ShoppingCartRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ShoppingCart::class);
    }

    public function findActiveForUser(User $user, \DateTimeImmutable $now): ?ShoppingCart
    {
        $cart = $this->createQueryBuilder('cart')
            ->andWhere('cart.user = :user')
            ->andWhere('cart.expiresAt > :now')
            ->setParameter('user', $user)
            ->setParameter('now', $now)
            ->orderBy('cart.updatedAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $cart;
    }

    public function findByGuestTokenHash(string $hash): ?ShoppingCart
    {
        return $this->createQueryBuilder('cart')
            ->andWhere('cart.guestTokenHash = :hash')
            ->setParameter('hash', $hash)
            ->getQuery()
            ->getOneOrNullResult();
    }

}
