<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203154500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Remove a redundant product promotion index; the variant foreign key already supplies its lookup index.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX IDX_PROMOTION_VARIANT ON product_promotion (variant_id)');
        $this->addSql('DROP INDEX idx_promo_variant_period ON product_promotion');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('CREATE INDEX idx_promo_variant_period ON product_promotion (variant_id, active, starts_at, ends_at)');
        $this->addSql('DROP INDEX IDX_PROMOTION_VARIANT ON product_promotion');
    }
}
