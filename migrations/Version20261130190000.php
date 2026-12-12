<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Run from the admin (Paramètres → Migrations). Existing quotes and invoices keep no number: their id stays their reference.
 * Each column is added only if missing, so the migration can run again safely.
 */
final class Version20261130190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Billing: quote and invoice numbers, client space (password, quote acceptance)';
    }

    public function up(Schema $schema): void
    {
        if (!$schema->getTable('quote')->hasColumn('number')) {
            $this->addSql('ALTER TABLE quote ADD COLUMN number INTEGER DEFAULT NULL');
        }
        if (!$schema->getTable('quote')->hasColumn('accepted_at')) {
            $this->addSql('ALTER TABLE quote ADD COLUMN accepted_at DATETIME DEFAULT NULL');
        }
        if (!$schema->getTable('prospect')->hasColumn('password')) {
            $this->addSql('ALTER TABLE prospect ADD COLUMN password VARCHAR(255) DEFAULT NULL');
        }
        $this->addSql('CREATE UNIQUE INDEX IF NOT EXISTS uniq_quote_number ON quote (discr, number)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX uniq_quote_number');
        $this->addSql('ALTER TABLE quote DROP COLUMN number');
        $this->addSql('ALTER TABLE quote DROP COLUMN accepted_at');
        $this->addSql('ALTER TABLE prospect DROP COLUMN password');
    }
}
