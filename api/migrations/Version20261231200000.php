<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Refunds recorded by the store, and the quantity that each paid order line took from the stock.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE order_refund (id CHAR(36) NOT NULL, payment_id CHAR(36) NOT NULL, amount_minor INT NOT NULL, currency VARCHAR(3) NOT NULL, refunded_on DATE NOT NULL, method VARCHAR(20) NOT NULL, reference VARCHAR(120) DEFAULT NULL, created_at DATETIME NOT NULL, UNIQUE INDEX uniq_order_refund_payment (payment_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 ENGINE = InnoDB');
        $this->addSql('ALTER TABLE order_refund ADD CONSTRAINT FK_ORDER_REFUND_PAYMENT FOREIGN KEY (payment_id) REFERENCES payment (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE order_item ADD stock_taken INT DEFAULT 0 NOT NULL');
        // Orders waiting for a stock check stay at 0: it is not known whether their articles were taken.
        $this->addSql("UPDATE order_item i JOIN customer_order o ON o.id = i.order_id SET i.stock_taken = i.quantity WHERE o.status = 'processing'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE order_refund');
        $this->addSql('ALTER TABLE order_item DROP stock_taken');
    }
}
