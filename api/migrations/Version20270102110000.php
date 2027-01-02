<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270102110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Optional fixed prices in naira and cedi, and the order total kept with each payment attempt.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE product ADD price_ngn_minor INT DEFAULT NULL, ADD price_ghs_minor INT DEFAULT NULL');
        $this->addSql('ALTER TABLE payment ADD order_total_minor INT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE product DROP price_ngn_minor, DROP price_ghs_minor');
        $this->addSql('ALTER TABLE payment DROP order_total_minor');
    }
}
