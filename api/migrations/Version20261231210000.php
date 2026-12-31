<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231210000 extends AbstractMigration
{
    /** What the coupon took off: the unit prices saved with the order already include the product promotions. */
    private const COUPON_DISCOUNT = '((SELECT SUM(i.unit_price_minor * i.quantity) FROM order_item i WHERE i.order_id = o.id) + o.shipping_minor - o.total_minor)';

    public function getDescription(): string
    {
        return 'Coupon uses: held by an order, given back when it closes unpaid.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE coupon_redemption ADD released_at DATETIME DEFAULT NULL');
        // The order did not keep its coupon, only the cart did. Orders being paid: their cart is locked, so its coupon is theirs.
        $this->addSql('INSERT INTO coupon_redemption (id, coupon_id, order_id, user_id, discount_minor, currency, redeemed_at) SELECT UUID(), c.coupon_id, o.id, o.customer_id, '.self::COUPON_DISCOUNT.', o.currency, o.created_at'
            ." FROM customer_order o JOIN shopping_cart c ON c.active_checkout_order_id = o.id WHERE o.status = 'pending' AND c.coupon_id IS NOT NULL AND ".self::COUPON_DISCOUNT.' > 0 AND NOT EXISTS (SELECT 1 FROM coupon_redemption r WHERE r.order_id = o.id)');
        // Paid orders: only when the cart still has a coupon that gives exactly the discount of the order. The others are not guessed.
        $this->addSql('INSERT INTO coupon_redemption (id, coupon_id, order_id, user_id, discount_minor, currency, redeemed_at) SELECT UUID(), k.id, o.id, o.customer_id, '.self::COUPON_DISCOUNT.', o.currency, o.created_at'
            ." FROM customer_order o JOIN shopping_cart c ON c.id = (SELECT p.checkout_cart_id FROM payment p WHERE p.order_id = o.id AND p.status = 'paid' ORDER BY p.created_at LIMIT 1) JOIN coupon k ON k.id = c.coupon_id"
            ." WHERE o.status NOT IN ('pending', 'paid_refund_due', 'cancelled_refund_due', 'refunded') AND ".self::COUPON_DISCOUNT.' > 0 AND o.shipping_minor = 0 AND o.total_minor + '.self::COUPON_DISCOUNT.' = o.subtotal_minor'
            ." AND ".self::COUPON_DISCOUNT." = IF(k.discount_type = 'percent', FLOOR(o.subtotal_minor * k.discount_value / 100), LEAST(o.subtotal_minor, k.discount_value)) AND NOT EXISTS (SELECT 1 FROM coupon_redemption r WHERE r.order_id = o.id)");
        $this->addSql('UPDATE coupon k SET k.usage_count = GREATEST(k.usage_count, (SELECT COUNT(*) FROM coupon_redemption r WHERE r.coupon_id = k.id))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DELETE FROM coupon_redemption WHERE released_at IS NOT NULL');
        $this->addSql('ALTER TABLE coupon_redemption DROP released_at');
    }
}
