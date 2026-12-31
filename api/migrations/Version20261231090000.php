<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store the payer phone, channel, hosted payment page, failure code and last status check of a payment attempt.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE payment ADD payer_phone VARCHAR(20) DEFAULT NULL, ADD channel VARCHAR(20) DEFAULT NULL, ADD redirect_url VARCHAR(500) DEFAULT NULL, ADD failure_code VARCHAR(40) DEFAULT NULL, ADD last_checked_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE payment DROP payer_phone, DROP channel, DROP redirect_url, DROP failure_code, DROP last_checked_at');
    }
}
