<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Run from the admin (Paramètres → Migrations). Custom fields (docs/13-business-next-plan.md step 27): their
 * definitions, and a JSON column for their values on clients and prospects, products, deals and suppliers. New
 * table and nullable columns only: existing records keep no custom value.
 */
final class Version20261229090000 extends AbstractMigration
{
    private const array TABLES = ['prospect', 'product', 'deal', 'supplier'];

    public function getDescription(): string
    {
        return 'Custom fields (custom_field, custom_fields on prospect, product, deal, supplier)';
    }

    public function up(Schema $schema): void
    {
        if (!$schema->hasTable('custom_field')) {
            $this->addSql('CREATE TABLE custom_field (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, resource VARCHAR(20) NOT NULL, name VARCHAR(40) NOT NULL, label VARCHAR(80) NOT NULL, type VARCHAR(10) NOT NULL, choices CLOB DEFAULT NULL, in_list BOOLEAN DEFAULT 0 NOT NULL, position INTEGER DEFAULT 0 NOT NULL)');
            $this->addSql('CREATE UNIQUE INDEX uniq_custom_field ON custom_field (resource, name)');
        }
        foreach (self::TABLES as $table) {
            if (!$schema->getTable($table)->hasColumn('custom_fields')) {
                $this->addSql(sprintf('ALTER TABLE %s ADD COLUMN custom_fields CLOB DEFAULT NULL', $table));
            }
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE custom_field');
        foreach (self::TABLES as $table) {
            $this->addSql(sprintf('ALTER TABLE %s DROP COLUMN custom_fields', $table));
        }
    }
}
