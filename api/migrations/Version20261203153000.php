<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203153000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add scheduled percentage or fixed discounts for product variants.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE product_promotion (id CHAR(36) NOT NULL, discount_type VARCHAR(20) NOT NULL, discount_value INT NOT NULL, currency VARCHAR(3) DEFAULT NULL, starts_at DATETIME NOT NULL, ends_at DATETIME NOT NULL, active TINYINT DEFAULT 1 NOT NULL, variant_id CHAR(36) NOT NULL, INDEX idx_promo_variant_period (variant_id, active, starts_at, ends_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 ENGINE = InnoDB');
        $this->addSql('ALTER TABLE product_promotion ADD CONSTRAINT FK_PRODUCT_PROMOTION_VARIANT FOREIGN KEY (variant_id) REFERENCES product_variant (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE product_promotion DROP FOREIGN KEY FK_PRODUCT_PROMOTION_VARIANT');
        $this->addSql('DROP TABLE product_promotion');
    }
}
