<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Run from the admin (Paramètres → Migrations). Import profiles and history (docs/12-import-export-plan.md): until
 * it runs, App\Exchange\DoctrineExchangeStore keeps them in the session, so nothing breaks before.
 */
final class Version20261220090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Import profiles and history (exchange_profile, exchange_run)';
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable('exchange_profile')) {
            return;
        }
        $this->addSql('CREATE TABLE exchange_profile (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, updated_at DATETIME NOT NULL, resource VARCHAR(60) NOT NULL, name VARCHAR(120) NOT NULL, settings CLOB NOT NULL, kind VARCHAR(10) DEFAULT \'import\' NOT NULL)');
        $this->addSql('CREATE UNIQUE INDEX uniq_exchange_profile ON exchange_profile (resource, kind, name)');
        $this->addSql('CREATE TABLE exchange_run (undone_at DATETIME DEFAULT NULL, id VARCHAR(32) NOT NULL, resource VARCHAR(60) NOT NULL, file VARCHAR(255) NOT NULL, profile VARCHAR(120) DEFAULT NULL, user_name VARCHAR(180) DEFAULT NULL, created_at DATETIME NOT NULL, counts CLOB NOT NULL, changes CLOB NOT NULL, kind VARCHAR(10) DEFAULT \'import\' NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_exchange_run_resource ON exchange_run (resource, created_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE exchange_profile');
        $this->addSql('DROP TABLE exchange_run');
    }
}
