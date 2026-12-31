<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Remember the cart of a payment attempt, to detect a second payment for the same cart.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE payment ADD checkout_cart_id CHAR(36) DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_payment_checkout_cart ON payment (checkout_cart_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_payment_checkout_cart ON payment');
        $this->addSql('ALTER TABLE payment DROP checkout_cart_id');
    }
}
