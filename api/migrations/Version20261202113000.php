<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202113000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add optional managed media images to product categories.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE category ADD image_path VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE category DROP image_path');
    }
}
