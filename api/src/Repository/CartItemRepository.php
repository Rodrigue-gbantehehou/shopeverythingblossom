<?php

namespace App\Repository;

use App\Entity\CartItem;
use App\Entity\ShoppingCart;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<CartItem> */
final class CartItemRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CartItem::class);
    }

    /** @return list<CartItem> */
    public function findForCart(ShoppingCart $cart): array
    {
        return $this->createQueryBuilder('item')
            ->innerJoin('item.variant', 'variant')->addSelect('variant')
            ->innerJoin('variant.product', 'product')->addSelect('product')
            ->leftJoin('variant.inventory', 'inventory')->addSelect('inventory')
            ->andWhere('item.cart = :cart')
            ->setParameter('cart', $cart)
            ->orderBy('variant.sku', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findForCartAndVariant(ShoppingCart $cart, string $variantId): ?CartItem
    {
        return $this->createQueryBuilder('item')
            ->innerJoin('item.variant', 'variant')->addSelect('variant')
            ->innerJoin('variant.product', 'product')->addSelect('product')
            ->leftJoin('variant.inventory', 'inventory')->addSelect('inventory')
            ->andWhere('item.cart = :cart')
            ->andWhere('variant.id = :variantId')
            ->setParameter('cart', $cart)
            ->setParameter('variantId', $variantId)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
