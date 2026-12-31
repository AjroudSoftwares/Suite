<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Until it has run, deals keep the usual stages. */
final class Version20261231090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Own deal stages: deal_stage';
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable('deal_stage')) {
            return;
        }
        $this->addSql('CREATE TABLE deal_stage (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, code VARCHAR(20) NOT NULL, label VARCHAR(60) DEFAULT NULL, probability INTEGER NOT NULL, position INTEGER NOT NULL)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_84A3507577153098 ON deal_stage (code)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE deal_stage');
    }
}
