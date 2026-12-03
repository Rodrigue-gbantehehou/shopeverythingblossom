<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202124500 extends AbstractMigration
{
    public function getDescription(): string { return 'Store localized newsletter campaign drafts; no sending workflow.'; }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE newsletter_campaign (id CHAR(36) NOT NULL, name VARCHAR(120) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE newsletter_campaign_translation (id CHAR(36) NOT NULL, campaign_id CHAR(36) NOT NULL, locale VARCHAR(2) NOT NULL, subject VARCHAR(180) NOT NULL, body LONGTEXT NOT NULL, INDEX IDX_6676D9CF639F774 (campaign_id), UNIQUE INDEX uniq_newsletter_campaign_locale (campaign_id, locale), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE newsletter_campaign_translation ADD CONSTRAINT FK_6676D9CF639F774 FOREIGN KEY (campaign_id) REFERENCES newsletter_campaign (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE newsletter_campaign_translation DROP FOREIGN KEY FK_6676D9CF639F774');
        $this->addSql('DROP TABLE newsletter_campaign_translation');
        $this->addSql('DROP TABLE newsletter_campaign');
    }
}
