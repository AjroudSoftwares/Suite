<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Run from the admin (Paramètres → Migrations). Recurring invoices (docs/13-business-next-plan.md step 2): their own
 * table, so invoices keep working before it runs; until then the hourly tick skips them and reports it.
 */
final class Version20261221090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Recurring invoices (recurring_invoice)';
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable('recurring_invoice')) {
            return;
        }
        $this->addSql('CREATE TABLE recurring_invoice (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, frequency VARCHAR(10) DEFAULT \'month\' NOT NULL, next_date DATE NOT NULL, active BOOLEAN DEFAULT 1 NOT NULL, created INTEGER DEFAULT 0 NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, template_id BLOB NOT NULL, last_invoice_id BLOB DEFAULT NULL, created_by_id INTEGER DEFAULT NULL, modified_by_id INTEGER DEFAULT NULL, CONSTRAINT FK_489382CD5DA0FB8 FOREIGN KEY (template_id) REFERENCES quote (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_489382CDC0FD9B17 FOREIGN KEY (last_invoice_id) REFERENCES quote (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_489382CDB03A8386 FOREIGN KEY (created_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_489382CD99049ECE FOREIGN KEY (modified_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX idx_recurring_invoice_next ON recurring_invoice (active, next_date)');
        $this->addSql('CREATE INDEX IDX_489382CD5DA0FB8 ON recurring_invoice (template_id)');
        $this->addSql('CREATE INDEX IDX_489382CDC0FD9B17 ON recurring_invoice (last_invoice_id)');
        $this->addSql('CREATE INDEX IDX_489382CDB03A8386 ON recurring_invoice (created_by_id)');
        $this->addSql('CREATE INDEX IDX_489382CD99049ECE ON recurring_invoice (modified_by_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE recurring_invoice');
    }
}
