<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203171000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Persist verified payment webhook event IDs for replay protection.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE payment_webhook_receipt (id CHAR(36) NOT NULL, provider VARCHAR(80) NOT NULL, event_id VARCHAR(190) NOT NULL, received_at DATETIME NOT NULL, UNIQUE INDEX uniq_payment_webhook_provider_event (provider, event_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE payment_webhook_receipt');
    }
}
