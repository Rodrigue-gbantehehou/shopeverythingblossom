<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261129121233 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute les références, marques et licences des images du catalogue.';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE product ADD brand VARCHAR(180) DEFAULT NULL, ADD barcode VARCHAR(32) DEFAULT NULL, ADD package_quantity VARCHAR(80) DEFAULT NULL, ADD data_source_name VARCHAR(120) DEFAULT NULL, ADD data_source_url VARCHAR(500) DEFAULT NULL, ADD data_license VARCHAR(80) DEFAULT NULL, ADD data_license_url VARCHAR(500) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_D34A04AD97AE0266 ON product (barcode)');
        $this->addSql('ALTER TABLE product_image ADD source_attribution VARCHAR(255) DEFAULT NULL, ADD source_url VARCHAR(500) DEFAULT NULL, ADD license VARCHAR(80) DEFAULT NULL, ADD license_url VARCHAR(500) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP INDEX UNIQ_D34A04AD97AE0266 ON product');
        $this->addSql('ALTER TABLE product DROP brand, DROP barcode, DROP package_quantity, DROP data_source_name, DROP data_source_url, DROP data_license, DROP data_license_url');
        $this->addSql('ALTER TABLE product_image DROP source_attribution, DROP source_url, DROP license, DROP license_url');
    }
}
