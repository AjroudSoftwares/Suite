<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Run from the admin (Paramètres → Migrations). Quote validity (docs/13-business-next-plan.md step 24): the last day a
 * quote stands, and how many days new quotes get (Paramètres → Billing, 30 by default). Two new columns, existing
 * quotes keep no validity date.
 */
final class Version20261227090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Quote validity (quote.valid_until, billing_settings.quote_validity_days)';
    }

    public function up(Schema $schema): void
    {
        if (!$schema->getTable('quote')->hasColumn('valid_until')) {
            $this->addSql('ALTER TABLE quote ADD COLUMN valid_until DATE DEFAULT NULL');
        }
        if ($schema->hasTable('billing_settings') && !$schema->getTable('billing_settings')->hasColumn('quote_validity_days')) {
            $this->addSql('ALTER TABLE billing_settings ADD COLUMN quote_validity_days INTEGER DEFAULT 30 NOT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE quote DROP COLUMN valid_until');
        $this->addSql('ALTER TABLE billing_settings DROP COLUMN quote_validity_days');
    }
}
