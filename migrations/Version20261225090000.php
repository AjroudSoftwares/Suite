<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Run from the admin (Paramètres → Migrations). Notes on any record and contact people at a client
 * (docs/13-business-next-plan.md steps 17 and 18): two new tables, nothing else changes.
 */
final class Version20261225090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Notes on records (note) and contact people at a client (contact_person)';
    }

    public function up(Schema $schema): void
    {
        if (!$schema->hasTable('note')) {
            $this->addSql('CREATE TABLE note (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, record_type VARCHAR(50) NOT NULL, record_id VARCHAR(36) NOT NULL, text CLOB NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, created_by_id INTEGER DEFAULT NULL, modified_by_id INTEGER DEFAULT NULL, CONSTRAINT FK_CFBDFA14B03A8386 FOREIGN KEY (created_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_CFBDFA1499049ECE FOREIGN KEY (modified_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
            $this->addSql('CREATE INDEX note_record ON note (record_type, record_id)');
            $this->addSql('CREATE INDEX IDX_CFBDFA14B03A8386 ON note (created_by_id)');
            $this->addSql('CREATE INDEX IDX_CFBDFA1499049ECE ON note (modified_by_id)');
        }
        if (!$schema->hasTable('contact_person')) {
            $this->addSql('CREATE TABLE contact_person (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(120) NOT NULL, role VARCHAR(120) DEFAULT NULL, email VARCHAR(180) DEFAULT NULL, phone VARCHAR(40) DEFAULT NULL, main BOOLEAN DEFAULT 0 NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, prospect_id INTEGER NOT NULL, created_by_id INTEGER DEFAULT NULL, modified_by_id INTEGER DEFAULT NULL, CONSTRAINT FK_A44EE6F7D182060A FOREIGN KEY (prospect_id) REFERENCES prospect (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_A44EE6F7B03A8386 FOREIGN KEY (created_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_A44EE6F799049ECE FOREIGN KEY (modified_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
            $this->addSql('CREATE INDEX IDX_A44EE6F7D182060A ON contact_person (prospect_id)');
            $this->addSql('CREATE INDEX IDX_A44EE6F7B03A8386 ON contact_person (created_by_id)');
            $this->addSql('CREATE INDEX IDX_A44EE6F799049ECE ON contact_person (modified_by_id)');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE note');
        $this->addSql('DROP TABLE contact_person');
    }
}
