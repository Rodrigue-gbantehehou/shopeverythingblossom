<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store the naira rate and the bank details of payments made from Nigeria.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE payment ADD exchange_rate INT DEFAULT NULL, ADD exchange_rate_date DATETIME DEFAULT NULL, ADD bank_details JSON DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE payment DROP exchange_rate, DROP exchange_rate_date, DROP bank_details');
    }
}
