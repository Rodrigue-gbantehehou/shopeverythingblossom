<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204153000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Link active checkout to carts and record payment expiry and reserved order quantities.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE shopping_cart ADD active_checkout_order_id CHAR(36) DEFAULT NULL');
        $this->addSql('ALTER TABLE payment ADD expires_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE order_item ADD reserved_quantity INT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE order_item DROP reserved_quantity');
        $this->addSql('ALTER TABLE payment DROP expires_at');
        $this->addSql('ALTER TABLE shopping_cart DROP active_checkout_order_id');
    }
}
