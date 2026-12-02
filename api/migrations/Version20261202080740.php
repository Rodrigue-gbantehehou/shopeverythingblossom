<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261202080740 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE shopping_cart ADD coupon_id CHAR(36) DEFAULT NULL');
        $this->addSql(<<<'SQL'
            ALTER TABLE
                shopping_cart
            ADD
                CONSTRAINT FK_72AAD4F666C5951B FOREIGN KEY (coupon_id) REFERENCES coupon (id) ON DELETE
            SET
                NULL
        SQL);
        $this->addSql('CREATE INDEX IDX_72AAD4F666C5951B ON shopping_cart (coupon_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE shopping_cart DROP FOREIGN KEY FK_72AAD4F666C5951B');
        $this->addSql('DROP INDEX IDX_72AAD4F666C5951B ON shopping_cart');
        $this->addSql('ALTER TABLE shopping_cart DROP coupon_id');
    }
}
