<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the activity log, the device of each session, and the right to read the log for the super administrator.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE activity_log (id BIGINT AUTO_INCREMENT NOT NULL, seq BIGINT DEFAULT NULL, chain_hash VARCHAR(64) DEFAULT NULL, occurred_at DATETIME NOT NULL, category VARCHAR(20) NOT NULL, action VARCHAR(40) NOT NULL, source VARCHAR(60) NOT NULL, actor_type VARCHAR(10) NOT NULL, actor_id VARCHAR(36) DEFAULT NULL, actor_email VARCHAR(190) DEFAULT NULL, actor_roles VARCHAR(190) DEFAULT NULL, object_type VARCHAR(40) NOT NULL, object_id VARCHAR(36) DEFAULT NULL, object_label VARCHAR(190) DEFAULT NULL, changes LONGTEXT NOT NULL, ip VARCHAR(45) DEFAULT NULL, device VARCHAR(190) DEFAULT NULL, country VARCHAR(2) DEFAULT NULL, signature VARCHAR(64) NOT NULL, INDEX idx_activity_date (occurred_at), INDEX idx_activity_category (category, id), INDEX idx_activity_actor (actor_type, actor_email), UNIQUE INDEX uniq_activity_seq (seq), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 ENGINE = InnoDB');
        $this->addSql('CREATE TABLE activity_chain (id INT NOT NULL, head_seq BIGINT NOT NULL, head_hash VARCHAR(64) NOT NULL, anchor_seq BIGINT NOT NULL, anchor_hash VARCHAR(64) NOT NULL, signature VARCHAR(64) NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 ENGINE = InnoDB');
        $this->addSql("INSERT INTO activity_chain (id, head_seq, head_hash, anchor_seq, anchor_hash, signature) VALUES (1, 0, '', 0, '', '')");
        $this->addSql('ALTER TABLE refresh_token ADD started_at DATETIME DEFAULT NULL, ADD ip VARCHAR(45) DEFAULT NULL, ADD device VARCHAR(190) DEFAULT NULL, ADD device_model VARCHAR(80) DEFAULT NULL');
        $this->addSql("INSERT INTO permission (id, module, action, label, active) SELECT UUID(), 'activity', 'read', 'Activity log: read', 1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM permission WHERE module = 'activity' AND action = 'read')");
        $this->addSql("INSERT IGNORE INTO role_permission_assignment (role_id, permission_id) SELECT role.id, permission.id FROM user_role role CROSS JOIN permission WHERE role.code = 'super_admin' AND permission.module = 'activity' AND permission.action = 'read'");
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((int) $this->connection->fetchOne('SELECT COUNT(*) FROM activity_log') > 0, 'The activity log is not empty: it is never deleted by a migration.');
        $this->addSql('DROP TABLE activity_log');
        $this->addSql('DROP TABLE activity_chain');
        $this->addSql('ALTER TABLE refresh_token DROP started_at, DROP ip, DROP device, DROP device_model');
    }
}
