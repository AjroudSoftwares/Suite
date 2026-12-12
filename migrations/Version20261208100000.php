<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Run from the admin (Paramètres → Migrations). Deployed before the code that uses the columns. */
final class Version20261208100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Leads: budget, timeline and where the visitor came from, on contact and meeting requests';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable('contact');
        if (!$table->hasColumn('budget')) {
            $this->addSql('ALTER TABLE contact ADD COLUMN budget VARCHAR(20) DEFAULT NULL');
        }
        if (!$table->hasColumn('timeline')) {
            $this->addSql('ALTER TABLE contact ADD COLUMN timeline VARCHAR(20) DEFAULT NULL');
        }
        if (!$table->hasColumn('attribution')) {
            $this->addSql('ALTER TABLE contact ADD COLUMN attribution CLOB DEFAULT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE contact DROP COLUMN budget');
        $this->addSql('ALTER TABLE contact DROP COLUMN timeline');
        $this->addSql('ALTER TABLE contact DROP COLUMN attribution');
    }
}
