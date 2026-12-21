<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Run from the admin (Paramètres → Migrations) or with app:migrate. Local invoicing (docs/13-business-next-plan.md
 * step 11): stamp duty on invoices and expenses, the client's tax number, and the billing settings. The columns are
 * read by the invoice, client and expense pages of 0.22.0, so it is run before that code or right with it.
 */
final class Version20261223090000 extends AbstractMigration
{
    private const array COLUMNS = [['quote', 'stamp_duty', 'DOUBLE PRECISION'], ['expense', 'stamp_duty', 'DOUBLE PRECISION'], ['prospect', 'tax_id', 'VARCHAR(50)']];

    public function getDescription(): string
    {
        return 'Stamp duty on invoices and expenses, tax number of clients, billing settings';
    }

    public function up(Schema $schema): void
    {
        foreach (self::COLUMNS as [$table, $column, $type]) {
            if (!$schema->getTable($table)->hasColumn($column)) {
                $this->addSql(\sprintf('ALTER TABLE %s ADD COLUMN %s %s DEFAULT NULL', $table, $column, $type));
            }
        }
        if (!$schema->hasTable('billing_settings')) {
            $this->addSql('CREATE TABLE billing_settings (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, stamp_duty DOUBLE PRECISION DEFAULT 0 NOT NULL, stamp_currency VARCHAR(3) DEFAULT \'TND\' NOT NULL)');
        }
    }

    public function down(Schema $schema): void
    {
        foreach (self::COLUMNS as [$table, $column]) {
            $this->addSql(\sprintf('ALTER TABLE %s DROP COLUMN %s', $table, $column));
        }
        $this->addSql('DROP TABLE billing_settings');
    }
}
