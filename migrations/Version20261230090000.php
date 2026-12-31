<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Run from the admin (Paramètres → Migrations) or with app:migrate, before the code that reads these columns is
 * deployed: every client page and the pipeline use them.
 */
final class Version20261230090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'CRM: phone, website, source and owner of prospects and clients; lost reason and last stage change of deals';
    }

    public function up(Schema $schema): void
    {
        $columns = [
            'prospect' => ['phone' => 'VARCHAR(40) DEFAULT NULL', 'website' => 'VARCHAR(255) DEFAULT NULL', 'source' => 'VARCHAR(60) DEFAULT NULL', 'owner_id' => 'INTEGER DEFAULT NULL REFERENCES "user" (id) ON DELETE SET NULL'],
            'deal' => ['lost_reason' => 'VARCHAR(20) DEFAULT NULL', 'stage_changed_at' => 'DATETIME DEFAULT NULL'],
        ];
        foreach ($columns as $table => $added) {
            foreach ($added as $column => $definition) {
                if (!$schema->getTable($table)->hasColumn($column)) {
                    $this->addSql(\sprintf('ALTER TABLE %s ADD COLUMN %s %s', $table, $column, $definition));
                }
            }
        }
        $this->addSql('CREATE INDEX IF NOT EXISTS IDX_C9CE8C7D7E3C61F9 ON prospect (owner_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IDX_C9CE8C7D7E3C61F9');
        foreach (['prospect' => ['phone', 'website', 'source', 'owner_id'], 'deal' => ['lost_reason', 'stage_changed_at']] as $table => $columns) {
            foreach ($columns as $column) {
                $this->addSql(\sprintf('ALTER TABLE %s DROP COLUMN %s', $table, $column));
            }
        }
    }
}
