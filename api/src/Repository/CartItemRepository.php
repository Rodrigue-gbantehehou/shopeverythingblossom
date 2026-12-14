<?php

namespace App\Repository;

use App\Entity\CartItem;
use App\Entity\ShoppingCart;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<CartItem> */
final class CartItemRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry) { parent::__construct($registry, CartItem::class); }

    /** @return list<CartItem> */
    public function findForCart(ShoppingCart $cart): array
    {
        return $this->createQueryBuilder('item')->innerJoin('item.product', 'product')->addSelect('product')
            ->andWhere('item.cart = :cart')->setParameter('cart', $cart)->orderBy('product.slug', 'ASC')->getQuery()->getResult();
    }

    public function findForCartAndProduct(ShoppingCart $cart, string $productId): ?CartItem
    {
        return $this->createQueryBuilder('item')->innerJoin('item.product', 'product')->addSelect('product')
            ->andWhere('item.cart = :cart')->andWhere('product.id = :productId')
            ->setParameter('cart', $cart)->setParameter('productId', $productId)->getQuery()->getOneOrNullResult();
    }
}
