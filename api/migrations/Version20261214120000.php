<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Replace variants and markets with product-level XOF price and stock after conflict preflight.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        // Complete every conflict check before queuing any DDL. MySQL DDL cannot
        // be rolled back, so ambiguous operational data must stop the migration.
        $conflicts = [
            'products with multiple variants' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM (SELECT product_id FROM product_variant GROUP BY product_id HAVING COUNT(*) > 1) conflicts'),
            'non-XOF or divergent variant/market prices' => (int) $this->connection->fetchOne("SELECT COUNT(DISTINCT variant.id) FROM product_variant variant LEFT JOIN product_variant_market_price market_price ON market_price.variant_id = variant.id LEFT JOIN sales_market market ON market.id = market_price.market_id WHERE variant.currency <> 'XOF' OR (market_price.id IS NOT NULL AND (market.currency <> 'XOF' OR market_price.amount_minor <> variant.price_minor))"),
            'scheduled promotions' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM product_promotion'),
            'reserved inventory' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM inventory_stock WHERE reserved > 0'),
            'pending payments' => (int) $this->connection->fetchOne("SELECT COUNT(*) FROM payment WHERE status = 'pending'"),
            'carts locked to an active checkout' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM shopping_cart WHERE active_checkout_order_id IS NOT NULL'),
        ];
        $found = array_filter($conflicts, static fn (int $count): bool => $count > 0);
        if ($found !== []) {
            $details = implode('; ', array_map(static fn (string $label, int $count): string => sprintf('%s: %d', $label, $count), array_keys($found), array_values($found)));
            throw new \RuntimeException('Product catalogue migration stopped before any schema change; resolve these conflicts first: '.$details.'.');
        }

        $this->addSql('ALTER TABLE product ADD price_minor INT DEFAULT NULL, ADD promotion_price_minor INT DEFAULT NULL, ADD stock_quantity INT DEFAULT 0 NOT NULL');
        $this->addSql('UPDATE product p INNER JOIN product_variant v ON v.product_id = p.id LEFT JOIN inventory_stock s ON s.variant_id = v.id SET p.price_minor = v.price_minor, p.stock_quantity = COALESCE(s.on_hand, 0)');

        $this->addSql('ALTER TABLE cart_item ADD product_id CHAR(36) DEFAULT NULL');
        $this->addSql('UPDATE cart_item ci INNER JOIN product_variant v ON v.id = ci.variant_id SET ci.product_id = v.product_id');
        $this->addSql('ALTER TABLE cart_item DROP FOREIGN KEY FK_F0FE25273B69A9AF');
        $this->addSql('DROP INDEX IDX_F0FE25273B69A9AF ON cart_item');
        $this->addSql('DROP INDEX uniq_cart_variant ON cart_item');
        $this->addSql('ALTER TABLE cart_item DROP variant_id, CHANGE product_id product_id CHAR(36) NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_cart_product ON cart_item (cart_id, product_id)');
        $this->addSql('CREATE INDEX IDX_F0FE25274584665A ON cart_item (product_id)');
        $this->addSql('ALTER TABLE cart_item ADD CONSTRAINT FK_F0FE25274584665A FOREIGN KEY (product_id) REFERENCES product (id) ON DELETE RESTRICT');

        $this->addSql('ALTER TABLE shopping_cart DROP FOREIGN KEY FK_72AAD4F6622F3F37');
        $this->addSql('DROP INDEX IDX_72AAD4F6622F3F37 ON shopping_cart');
        $this->addSql('ALTER TABLE shopping_cart DROP market_id');

        $this->addSql('ALTER TABLE inventory_movement DROP FOREIGN KEY FK_40972F663B69A9AF');
        $this->addSql('ALTER TABLE product_promotion DROP FOREIGN KEY FK_PRODUCT_PROMOTION_VARIANT');
        $this->addSql('ALTER TABLE product_variant_market_price DROP FOREIGN KEY FK_A7831CC63B69A9AF');
        $this->addSql('ALTER TABLE product_variant_market_price DROP FOREIGN KEY FK_A7831CC6622F3F37');
        $this->addSql('DROP TABLE inventory_movement');
        $this->addSql('DROP TABLE inventory_stock');
        $this->addSql('DROP TABLE product_promotion');
        $this->addSql('DROP TABLE product_variant_market_price');
        $this->addSql('DROP TABLE sales_market');
        $this->addSql('DROP TABLE product_variant');
        $this->addSql('ALTER TABLE order_item CHANGE sku sku VARCHAR(80) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Variant inventory history and market-specific data were intentionally removed.');
    }
}
