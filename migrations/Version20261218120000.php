<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Run from the admin (Paramètres → Migrations). Deployed one release before the code that reads the lines
 * (docs/11-ai-and-launch-plan.md §3 B): a new table only, existing quotes and invoices are untouched.
 */
final class Version20261218120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Quotes and invoices: line items (description, quantity, unit, unit price)';
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable('document_line')) {
            return;
        }
        $this->addSql('CREATE TABLE document_line (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, position INTEGER DEFAULT 0 NOT NULL, description CLOB NOT NULL, quantity DOUBLE PRECISION DEFAULT 1 NOT NULL, unit VARCHAR(20) DEFAULT NULL, unit_price DOUBLE PRECISION DEFAULT 0 NOT NULL, document_id BLOB NOT NULL --(DC2Type:ulid)
        , CONSTRAINT FK_76A03865C33F7837 FOREIGN KEY (document_id) REFERENCES quote (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_76A03865C33F7837 ON document_line (document_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE document_line');
    }
}
