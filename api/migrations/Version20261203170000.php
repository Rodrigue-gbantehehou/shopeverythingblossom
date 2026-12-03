<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add owner-managed commerce settings permissions for existing installations.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("INSERT INTO permission (id, module, action, label, active) SELECT UUID(), 'commerce_settings', 'read', 'Commerce settings: read', 1 WHERE NOT EXISTS (SELECT 1 FROM permission WHERE module = 'commerce_settings' AND action = 'read')");
        $this->addSql("INSERT INTO permission (id, module, action, label, active) SELECT UUID(), 'commerce_settings', 'manage', 'Commerce settings: manage', 1 WHERE NOT EXISTS (SELECT 1 FROM permission WHERE module = 'commerce_settings' AND action = 'manage')");
        $this->addSql("INSERT IGNORE INTO role_permission_assignment (role_id, permission_id) SELECT role.id, permission.id FROM user_role role CROSS JOIN permission WHERE role.code = 'super_admin' AND permission.module = 'commerce_settings' AND permission.action IN ('read', 'manage')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE assignment FROM role_permission_assignment assignment INNER JOIN user_role role ON role.id = assignment.role_id INNER JOIN permission ON permission.id = assignment.permission_id WHERE role.code = 'super_admin' AND permission.module = 'commerce_settings' AND permission.action IN ('read', 'manage')");
        $this->addSql("DELETE FROM permission WHERE module = 'commerce_settings' AND action IN ('read', 'manage')");
    }
}
