<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202133000 extends AbstractMigration
{
    public function getDescription(): string { return 'Align newsletter campaign translation index with Doctrine mapping.'; }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE newsletter_campaign_translation RENAME INDEX IDX_6B1E852C9F3C6A5 TO IDX_6676D9CF639F774');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE newsletter_campaign_translation RENAME INDEX IDX_6676D9CF639F774 TO IDX_6B1E852C9F3C6A5');
    }
}
