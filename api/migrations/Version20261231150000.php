<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231150000 extends AbstractMigration
{
    /** Checked by the API but never created until now. */
    private const NEVER_CREATED = ['customers.manage', 'contact.read', 'contact.manage', 'reviews.read', 'reviews.manage'];

    /** Every permission the access screen offers. */
    private const NEEDED = [
        'dashboard.read', 'orders.read', 'orders.manage', 'catalog.read', 'catalog.manage', 'customers.read', 'customers.manage',
        'reviews.read', 'reviews.manage', 'contact.read', 'contact.manage', 'content.read', 'content.manage', 'media.read', 'media.manage',
        'coupons.read', 'coupons.manage', 'newsletter.read', 'newsletter.manage', 'commerce_settings.read', 'commerce_settings.manage',
        'roles.read', 'roles.manage', 'users.assign_roles',
    ];

    public function getDescription(): string
    {
        return 'Create the permissions the API already requires, give them to the administrators, and name the duplicate administrator role.';
    }

    public function up(Schema $schema): void
    {
        $existing = $this->connection->fetchFirstColumn("SELECT CONCAT(module, '.', action) FROM permission");
        // Somebody who manages both roles and permissions could already have created these rights for themselves.
        $managers = <<<'SQL'
            OR 2 = (SELECT COUNT(*) FROM (SELECT assignment.role_id FROM role_permission_assignment assignment
                INNER JOIN permission held ON held.id = assignment.permission_id
                WHERE held.active = 1 AND held.action = 'manage' AND held.module IN ('roles', 'permissions')) manager
            WHERE manager.role_id = role.id)
            SQL;
        foreach (self::NEEDED as $code) {
            [$module, $action] = explode('.', $code);
            $isNew = !in_array($code, $existing, true);
            if ($isNew) {
                $this->addSql('INSERT INTO permission (id, module, action, label, active) VALUES (UUID(), ?, ?, ?, 1)', [$module, $action, ucfirst(str_replace('_', ' ', $module)).': '.str_replace('_', ' ', $action)]);
            }
            if ($isNew || in_array($code, self::NEVER_CREATED, true)) {
                $this->addSql("INSERT IGNORE INTO role_permission_assignment (role_id, permission_id) SELECT role.id, permission.id FROM user_role role CROSS JOIN permission WHERE permission.module = ? AND permission.action = ? AND (role.code = 'super_admin' ".($isNew ? $managers : '').')', [$module, $action]);
            }
        }
        $this->addSql("UPDATE user_role SET name = 'Tableau de bord seulement (ancien rôle)' WHERE code = 'admin' AND name = 'ROLE_SUPER_ADMIN'");
    }

    public function down(Schema $schema): void
    {
        // No permission is removed: roles may rely on them now.
        $this->addSql("UPDATE user_role SET name = 'ROLE_SUPER_ADMIN' WHERE code = 'admin' AND name = 'Tableau de bord seulement (ancien rôle)'");
    }
}
