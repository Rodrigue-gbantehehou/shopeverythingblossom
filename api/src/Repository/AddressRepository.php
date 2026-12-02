<?php

namespace App\Repository;

use App\Entity\Address;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Address> */
final class AddressRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Address::class);
    }

    /** @return list<Address> */
    public function findForUser(User $user, int $page, int $pageSize): array
    {
        return $this->createQueryBuilder('address')
            ->andWhere('address.user = :user')
            ->setParameter('user', $user)
            ->orderBy('address.defaultShipping', 'DESC')
            ->addOrderBy('address.defaultBilling', 'DESC')
            ->addOrderBy('address.createdAt', 'ASC')
            ->setFirstResult(($page - 1) * $pageSize)
            ->setMaxResults($pageSize)
            ->getQuery()
            ->getResult();
    }

    public function countForUser(User $user): int
    {
        return (int) $this->createQueryBuilder('address')
            ->select('COUNT(address.id)')
            ->andWhere('address.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function findOwnedById(User $user, string $id): ?Address
    {
        return $this->findOneBy(['id' => $id, 'user' => $user]);
    }

    public function clearOtherDefaults(User $user, string $exceptAddressId, bool $shipping, bool $billing): void
    {
        if (!$shipping && !$billing) {
            return;
        }

        $query = $this->createQueryBuilder('address')
            ->update()
            ->andWhere('address.user = :user')
            ->andWhere('address.id != :exceptId')
            ->setParameter('user', $user)
            ->setParameter('exceptId', $exceptAddressId);

        if ($shipping) {
            $query->set('address.defaultShipping', ':falseShipping')->setParameter('falseShipping', false);
        }
        if ($billing) {
            $query->set('address.defaultBilling', ':falseBilling')->setParameter('falseBilling', false);
        }

        $query->getQuery()->execute();
    }
}
