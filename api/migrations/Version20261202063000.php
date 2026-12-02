<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202063000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add a rotatable version secret to revoke signed newsletter unsubscribe links.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE newsletter_subscriber ADD unsubscribe_token_version VARCHAR(64) DEFAULT NULL');
        $this->addSql('UPDATE newsletter_subscriber SET unsubscribe_token_version = SHA2(UUID(), 256) WHERE unsubscribe_token_version IS NULL');
        $this->addSql('ALTER TABLE newsletter_subscriber MODIFY unsubscribe_token_version VARCHAR(64) NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE newsletter_subscriber DROP unsubscribe_token_version');
    }
}
