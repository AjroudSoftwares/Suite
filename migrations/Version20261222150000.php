<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Run from the admin (Paramètres → Migrations). Attachments (docs/13-business-next-plan.md step 10): one new table,
 * nothing else changes; until it runs, the records' pages show no attachments.
 */
final class Version20261222150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Files kept with a record (attachment)';
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable('attachment')) {
            return;
        }
        $this->addSql('CREATE TABLE attachment (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, record_type VARCHAR(50) NOT NULL, record_id VARCHAR(36) NOT NULL, name VARCHAR(255) NOT NULL, path VARCHAR(255) NOT NULL, mime_type VARCHAR(100) NOT NULL, size INTEGER NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, created_by_id INTEGER DEFAULT NULL, modified_by_id INTEGER DEFAULT NULL, CONSTRAINT FK_795FD9BBB03A8386 FOREIGN KEY (created_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_795FD9BB99049ECE FOREIGN KEY (modified_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_795FD9BBB548B0F ON attachment (path)');
        $this->addSql('CREATE INDEX attachment_record ON attachment (record_type, record_id)');
        $this->addSql('CREATE INDEX IDX_795FD9BBB03A8386 ON attachment (created_by_id)');
        $this->addSql('CREATE INDEX IDX_795FD9BB99049ECE ON attachment (modified_by_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE attachment');
    }
}
