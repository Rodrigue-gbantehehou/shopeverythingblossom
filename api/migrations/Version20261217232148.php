<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261217232148 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Allow text-only campaign slides in the home hero.';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE campaign_banner ADD kind VARCHAR(16) DEFAULT \'product\' NOT NULL, CHANGE image_path image_path VARCHAR(180) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE campaign_banner DROP kind, CHANGE image_path image_path VARCHAR(180) NOT NULL');
    }
}
