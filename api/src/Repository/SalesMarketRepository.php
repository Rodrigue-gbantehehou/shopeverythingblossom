<?php

namespace App\Repository;

use App\Entity\SalesMarket;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<SalesMarket> */
final class SalesMarketRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SalesMarket::class);
    }

    /** @return list<SalesMarket> */
    public function findActiveMarkets(): array
    {
        return $this->createQueryBuilder('market')
            ->andWhere('market.active = true')
            ->orderBy('market.countryCode', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** @return list<SalesMarket> */
    public function findAllMarkets(): array
    {
        return $this->createQueryBuilder('market')
            ->orderBy('market.countryCode', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
