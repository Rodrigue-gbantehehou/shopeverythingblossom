<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261206120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Grant coupon administration permissions to existing super administrators.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("INSERT INTO permission (id, module, action, label, active) SELECT UUID(), 'coupons', 'read', 'Coupons: read', 1 WHERE NOT EXISTS (SELECT 1 FROM permission WHERE module = 'coupons' AND action = 'read')");
        $this->addSql("INSERT INTO permission (id, module, action, label, active) SELECT UUID(), 'coupons', 'manage', 'Coupons: manage', 1 WHERE NOT EXISTS (SELECT 1 FROM permission WHERE module = 'coupons' AND action = 'manage')");
        $this->addSql("INSERT IGNORE INTO role_permission_assignment (role_id, permission_id) SELECT role.id, permission.id FROM user_role role CROSS JOIN permission WHERE role.code = 'super_admin' AND permission.module = 'coupons' AND permission.action IN ('read', 'manage')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE assignment FROM role_permission_assignment assignment INNER JOIN user_role role ON role.id = assignment.role_id INNER JOIN permission ON permission.id = assignment.permission_id WHERE role.code = 'super_admin' AND permission.module = 'coupons' AND permission.action IN ('read', 'manage')");
        $this->addSql("DELETE FROM permission WHERE module = 'coupons' AND action IN ('read', 'manage')");
    }
}
