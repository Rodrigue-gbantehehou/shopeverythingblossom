<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Register commerce settings permissions without granting them to existing roles.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("INSERT INTO permission (id, module, action, label, active) SELECT UUID(), 'commerce_settings', 'read', 'Commerce settings: read', 1 WHERE NOT EXISTS (SELECT 1 FROM permission WHERE module = 'commerce_settings' AND action = 'read')");
        $this->addSql("INSERT INTO permission (id, module, action, label, active) SELECT UUID(), 'commerce_settings', 'manage', 'Commerce settings: manage', 1 WHERE NOT EXISTS (SELECT 1 FROM permission WHERE module = 'commerce_settings' AND action = 'manage')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM permission WHERE module = 'commerce_settings' AND action IN ('read', 'manage')");
    }
}
