<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261202061651 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add expiring email verification tokens and preserve access for accounts created before public registration.';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE user_account ADD email_verification_token_hash VARCHAR(64) DEFAULT NULL, ADD email_verification_expires_at DATETIME DEFAULT NULL');
        $this->addSql('UPDATE user_account SET email_verified_at = created_at WHERE email_verified_at IS NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE user_account DROP email_verification_token_hash, DROP email_verification_expires_at');
    }
}
