<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Index;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202133000 extends AbstractMigration
{
    public function getDescription(): string { return 'Align newsletter campaign translation index with Doctrine mapping.'; }

    public function up(Schema $schema): void
    {
        $indexes = $this->connection
            ->createSchemaManager()
            ->introspectTableIndexesByUnquotedName('newsletter_campaign_translation');
        $indexNames = array_map(
            static fn (Index $index): string => strtolower($index->getName()),
            $indexes,
        );

        $expected = strtolower('IDX_6676D9CF639F774');
        $legacy = strtolower('IDX_6B1E852C9F3C6A5');

        if (in_array($expected, $indexNames, true)) {
            return;
        }

        if (in_array($legacy, $indexNames, true)) {
            $this->addSql('ALTER TABLE newsletter_campaign_translation RENAME INDEX IDX_6B1E852C9F3C6A5 TO IDX_6676D9CF639F774');
            return;
        }

        $this->addSql('CREATE INDEX IDX_6676D9CF639F774 ON newsletter_campaign_translation (campaign_id)');
    }

    public function down(Schema $schema): void
    {
        // This is a schema-reconciliation migration. The expected index may
        // have been created by the preceding migration, so removing or
        // renaming it here could undo that migration's schema.
    }
}
