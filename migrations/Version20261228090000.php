<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Run from the admin (Paramètres → Migrations). Delivery notes (docs/13-business-next-plan.md step 25): two new
 * tables, nothing else changes.
 */
final class Version20261228090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Delivery notes (delivery_note, delivery_note_line)';
    }

    public function up(Schema $schema): void
    {
        if (!$schema->hasTable('delivery_note')) {
            $this->addSql('CREATE TABLE delivery_note (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, number INTEGER NOT NULL, date DATE NOT NULL, delivered_at DATE DEFAULT NULL, address CLOB DEFAULT NULL, notes CLOB DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, prospect_id INTEGER NOT NULL, document_id BLOB DEFAULT NULL, created_by_id INTEGER DEFAULT NULL, modified_by_id INTEGER DEFAULT NULL, CONSTRAINT FK_1E21328ED182060A FOREIGN KEY (prospect_id) REFERENCES prospect (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_1E21328EC33F7837 FOREIGN KEY (document_id) REFERENCES quote (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_1E21328EB03A8386 FOREIGN KEY (created_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_1E21328E99049ECE FOREIGN KEY (modified_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
            $this->addSql('CREATE UNIQUE INDEX UNIQ_1E21328E96901F54 ON delivery_note (number)');
            $this->addSql('CREATE INDEX IDX_1E21328ED182060A ON delivery_note (prospect_id)');
            $this->addSql('CREATE INDEX IDX_1E21328EC33F7837 ON delivery_note (document_id)');
            $this->addSql('CREATE INDEX IDX_1E21328EB03A8386 ON delivery_note (created_by_id)');
            $this->addSql('CREATE INDEX IDX_1E21328E99049ECE ON delivery_note (modified_by_id)');
            $this->addSql('CREATE TABLE delivery_note_line (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, description CLOB DEFAULT NULL, quantity DOUBLE PRECISION DEFAULT 1 NOT NULL, unit VARCHAR(20) DEFAULT NULL, position INTEGER DEFAULT 0 NOT NULL, delivery_note_id INTEGER NOT NULL, product_id INTEGER DEFAULT NULL, CONSTRAINT FK_350BE93C2CF3B78B FOREIGN KEY (delivery_note_id) REFERENCES delivery_note (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_350BE93C4584665A FOREIGN KEY (product_id) REFERENCES product (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
            $this->addSql('CREATE INDEX IDX_350BE93C2CF3B78B ON delivery_note_line (delivery_note_id)');
            $this->addSql('CREATE INDEX IDX_350BE93C4584665A ON delivery_note_line (product_id)');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE delivery_note_line');
        $this->addSql('DROP TABLE delivery_note');
    }
}
