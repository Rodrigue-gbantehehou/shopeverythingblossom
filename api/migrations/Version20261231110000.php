<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store the e-mails to send once an order is paid. Existing orders are not notified.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE order_notification (id CHAR(36) NOT NULL, order_id CHAR(36) NOT NULL, kind VARCHAR(20) NOT NULL, attempts INT DEFAULT 0 NOT NULL, next_attempt_at DATETIME NOT NULL, sent_at DATETIME DEFAULT NULL, INDEX IDX_BB94E2A08D9F6D38 (order_id), INDEX idx_order_notification_due (sent_at, next_attempt_at), UNIQUE INDEX uniq_order_notification_kind (order_id, kind), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 ENGINE = InnoDB');
        $this->addSql('ALTER TABLE order_notification ADD CONSTRAINT FK_ORDER_NOTIFICATION_ORDER FOREIGN KEY (order_id) REFERENCES customer_order (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE order_notification');
    }
}
