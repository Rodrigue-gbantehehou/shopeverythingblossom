<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261129140323 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add configurable sales markets and explicit variant prices per market.';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE product_variant_market_price (amount_minor INT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, id CHAR(36) NOT NULL, variant_id CHAR(36) NOT NULL, market_id CHAR(36) NOT NULL, UNIQUE INDEX uniq_variant_market_price (variant_id, market_id), INDEX IDX_A7831CC63B69A9AF (variant_id), INDEX IDX_A7831CC6622F3F37 (market_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 ENGINE = InnoDB');
        $this->addSql('CREATE TABLE sales_market (country_code VARCHAR(2) NOT NULL, currency VARCHAR(3) NOT NULL, active TINYINT DEFAULT 1 NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, id CHAR(36) NOT NULL, UNIQUE INDEX uniq_sales_market_country (country_code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 ENGINE = InnoDB');
        $this->addSql('ALTER TABLE product_variant_market_price ADD CONSTRAINT FK_A7831CC63B69A9AF FOREIGN KEY (variant_id) REFERENCES product_variant (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE product_variant_market_price ADD CONSTRAINT FK_A7831CC6622F3F37 FOREIGN KEY (market_id) REFERENCES sales_market (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE shopping_cart ADD market_id CHAR(36) DEFAULT NULL');
        $this->addSql('ALTER TABLE shopping_cart ADD CONSTRAINT FK_72AAD4F6622F3F37 FOREIGN KEY (market_id) REFERENCES sales_market (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_72AAD4F6622F3F37 ON shopping_cart (market_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE product_variant_market_price DROP FOREIGN KEY FK_A7831CC63B69A9AF');
        $this->addSql('ALTER TABLE product_variant_market_price DROP FOREIGN KEY FK_A7831CC6622F3F37');
        $this->addSql('DROP TABLE product_variant_market_price');
        $this->addSql('DROP TABLE sales_market');
        $this->addSql('ALTER TABLE shopping_cart DROP FOREIGN KEY FK_72AAD4F6622F3F37');
        $this->addSql('DROP INDEX IDX_72AAD4F6622F3F37 ON shopping_cart');
        $this->addSql('ALTER TABLE shopping_cart DROP market_id');
    }
}
