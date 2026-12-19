<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Run from the admin (Paramètres → Migrations). Deployed one release before the code that reads these tables
 * (docs/11-ai-and-launch-plan.md §3 H): new tables, and two nullable columns (credit notes on quote, product on
 * document_line), so existing records are untouched.
 */
final class Version20261219120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'ERP and CRM: suppliers, expenses, products and stock movements, payments, credit notes, deals, tasks, time entries';
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable('supplier')) {
            return;
        }
        $this->addSql('CREATE TABLE supplier (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(180) NOT NULL, email VARCHAR(180) DEFAULT NULL, phone VARCHAR(40) DEFAULT NULL, tax_id VARCHAR(40) DEFAULT NULL, website VARCHAR(255) DEFAULT NULL, address CLOB DEFAULT NULL, notes CLOB DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, created_by_id INTEGER DEFAULT NULL, modified_by_id INTEGER DEFAULT NULL, CONSTRAINT FK_9B2A6C7EB03A8386 FOREIGN KEY (created_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_9B2A6C7E99049ECE FOREIGN KEY (modified_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_9B2A6C7EB03A8386 ON supplier (created_by_id)');
        $this->addSql('CREATE INDEX IDX_9B2A6C7E99049ECE ON supplier (modified_by_id)');
        $this->addSql('CREATE TABLE product (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(180) NOT NULL, sku VARCHAR(60) DEFAULT NULL, type VARCHAR(20) DEFAULT \'service\' NOT NULL, description CLOB DEFAULT NULL, unit VARCHAR(20) DEFAULT NULL, unit_price DOUBLE PRECISION DEFAULT 0 NOT NULL, purchase_price DOUBLE PRECISION DEFAULT NULL, tva DOUBLE PRECISION DEFAULT 0 NOT NULL, stock_tracked BOOLEAN DEFAULT 0 NOT NULL, stock DOUBLE PRECISION DEFAULT 0 NOT NULL, stock_alert DOUBLE PRECISION DEFAULT NULL, active BOOLEAN DEFAULT 1 NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, created_by_id INTEGER DEFAULT NULL, modified_by_id INTEGER DEFAULT NULL, CONSTRAINT FK_D34A04ADB03A8386 FOREIGN KEY (created_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_D34A04AD99049ECE FOREIGN KEY (modified_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_D34A04ADB03A8386 ON product (created_by_id)');
        $this->addSql('CREATE INDEX IDX_D34A04AD99049ECE ON product (modified_by_id)');
        $this->addSql('CREATE TABLE expense (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, reference VARCHAR(80) DEFAULT NULL, category VARCHAR(30) DEFAULT NULL, date DATE NOT NULL, due_date DATE DEFAULT NULL, amount DOUBLE PRECISION NOT NULL, tva DOUBLE PRECISION DEFAULT 0 NOT NULL, currency VARCHAR(3) DEFAULT \'TND\' NOT NULL, paid_at DATE DEFAULT NULL, receipt VARCHAR(255) DEFAULT NULL, notes CLOB DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, supplier_id INTEGER NOT NULL, created_by_id INTEGER DEFAULT NULL, modified_by_id INTEGER DEFAULT NULL, CONSTRAINT FK_2D3A8DA62ADD6D8C FOREIGN KEY (supplier_id) REFERENCES supplier (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_2D3A8DA6B03A8386 FOREIGN KEY (created_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_2D3A8DA699049ECE FOREIGN KEY (modified_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX idx_expense_date ON expense (date)');
        $this->addSql('CREATE INDEX IDX_2D3A8DA62ADD6D8C ON expense (supplier_id)');
        $this->addSql('CREATE INDEX IDX_2D3A8DA6B03A8386 ON expense (created_by_id)');
        $this->addSql('CREATE INDEX IDX_2D3A8DA699049ECE ON expense (modified_by_id)');
        $this->addSql('CREATE TABLE stock_movement (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, date DATE NOT NULL, quantity DOUBLE PRECISION NOT NULL, reason VARCHAR(20) DEFAULT \'adjustment\' NOT NULL, reference VARCHAR(80) DEFAULT NULL, notes CLOB DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, product_id INTEGER NOT NULL, created_by_id INTEGER DEFAULT NULL, modified_by_id INTEGER DEFAULT NULL, CONSTRAINT FK_BB1BC1B54584665A FOREIGN KEY (product_id) REFERENCES product (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_BB1BC1B5B03A8386 FOREIGN KEY (created_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_BB1BC1B599049ECE FOREIGN KEY (modified_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX idx_stock_movement_date ON stock_movement (date)');
        $this->addSql('CREATE INDEX IDX_BB1BC1B54584665A ON stock_movement (product_id)');
        $this->addSql('CREATE INDEX IDX_BB1BC1B5B03A8386 ON stock_movement (created_by_id)');
        $this->addSql('CREATE INDEX IDX_BB1BC1B599049ECE ON stock_movement (modified_by_id)');
        $this->addSql('CREATE TABLE payment (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, date DATE NOT NULL, amount DOUBLE PRECISION NOT NULL, method VARCHAR(20) DEFAULT \'transfer\' NOT NULL, reference VARCHAR(80) DEFAULT NULL, notes CLOB DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, invoice_id BLOB NOT NULL, created_by_id INTEGER DEFAULT NULL, modified_by_id INTEGER DEFAULT NULL, CONSTRAINT FK_6D28840D2989F1FD FOREIGN KEY (invoice_id) REFERENCES quote (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_6D28840DB03A8386 FOREIGN KEY (created_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_6D28840D99049ECE FOREIGN KEY (modified_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX idx_payment_date ON payment (date)');
        $this->addSql('CREATE INDEX IDX_6D28840D2989F1FD ON payment (invoice_id)');
        $this->addSql('CREATE INDEX IDX_6D28840DB03A8386 ON payment (created_by_id)');
        $this->addSql('CREATE INDEX IDX_6D28840D99049ECE ON payment (modified_by_id)');
        $this->addSql('CREATE TABLE deal (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, title VARCHAR(180) NOT NULL, stage VARCHAR(20) DEFAULT \'lead\' NOT NULL, amount DOUBLE PRECISION DEFAULT NULL, currency VARCHAR(3) DEFAULT \'TND\' NOT NULL, probability INTEGER DEFAULT NULL, expected_close DATE DEFAULT NULL, closed_at DATETIME DEFAULT NULL, notes CLOB DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, prospect_id INTEGER DEFAULT NULL, quote_id BLOB DEFAULT NULL, owner_id INTEGER DEFAULT NULL, created_by_id INTEGER DEFAULT NULL, modified_by_id INTEGER DEFAULT NULL, CONSTRAINT FK_E3FEC116D182060A FOREIGN KEY (prospect_id) REFERENCES prospect (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_E3FEC116DB805178 FOREIGN KEY (quote_id) REFERENCES quote (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_E3FEC1167E3C61F9 FOREIGN KEY (owner_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_E3FEC116B03A8386 FOREIGN KEY (created_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_E3FEC11699049ECE FOREIGN KEY (modified_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX idx_deal_stage ON deal (stage)');
        $this->addSql('CREATE INDEX IDX_E3FEC116D182060A ON deal (prospect_id)');
        $this->addSql('CREATE INDEX IDX_E3FEC116DB805178 ON deal (quote_id)');
        $this->addSql('CREATE INDEX IDX_E3FEC1167E3C61F9 ON deal (owner_id)');
        $this->addSql('CREATE INDEX IDX_E3FEC116B03A8386 ON deal (created_by_id)');
        $this->addSql('CREATE INDEX IDX_E3FEC11699049ECE ON deal (modified_by_id)');
        $this->addSql('CREATE TABLE task (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, title VARCHAR(180) NOT NULL, type VARCHAR(20) DEFAULT \'todo\' NOT NULL, due_at DATETIME DEFAULT NULL, done BOOLEAN DEFAULT 0 NOT NULL, done_at DATETIME DEFAULT NULL, notes CLOB DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, prospect_id INTEGER DEFAULT NULL, deal_id INTEGER DEFAULT NULL, assignee_id INTEGER DEFAULT NULL, created_by_id INTEGER DEFAULT NULL, modified_by_id INTEGER DEFAULT NULL, CONSTRAINT FK_527EDB25D182060A FOREIGN KEY (prospect_id) REFERENCES prospect (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_527EDB25F60E2305 FOREIGN KEY (deal_id) REFERENCES deal (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_527EDB2559EC7D60 FOREIGN KEY (assignee_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_527EDB25B03A8386 FOREIGN KEY (created_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_527EDB2599049ECE FOREIGN KEY (modified_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX idx_task_due ON task (done, due_at)');
        $this->addSql('CREATE INDEX IDX_527EDB25D182060A ON task (prospect_id)');
        $this->addSql('CREATE INDEX IDX_527EDB25F60E2305 ON task (deal_id)');
        $this->addSql('CREATE INDEX IDX_527EDB2559EC7D60 ON task (assignee_id)');
        $this->addSql('CREATE INDEX IDX_527EDB25B03A8386 ON task (created_by_id)');
        $this->addSql('CREATE INDEX IDX_527EDB2599049ECE ON task (modified_by_id)');
        $this->addSql('CREATE TABLE time_entry (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, date DATE NOT NULL, hours DOUBLE PRECISION NOT NULL, description CLOB NOT NULL, billable BOOLEAN DEFAULT 1 NOT NULL, rate DOUBLE PRECISION DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, prospect_id INTEGER DEFAULT NULL, deal_id INTEGER DEFAULT NULL, user_id INTEGER DEFAULT NULL, invoice_id BLOB DEFAULT NULL, created_by_id INTEGER DEFAULT NULL, modified_by_id INTEGER DEFAULT NULL, CONSTRAINT FK_6E537C0CD182060A FOREIGN KEY (prospect_id) REFERENCES prospect (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_6E537C0CF60E2305 FOREIGN KEY (deal_id) REFERENCES deal (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_6E537C0CA76ED395 FOREIGN KEY (user_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_6E537C0C2989F1FD FOREIGN KEY (invoice_id) REFERENCES quote (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_6E537C0CB03A8386 FOREIGN KEY (created_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_6E537C0C99049ECE FOREIGN KEY (modified_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX idx_time_entry_date ON time_entry (date)');
        $this->addSql('CREATE INDEX IDX_6E537C0CD182060A ON time_entry (prospect_id)');
        $this->addSql('CREATE INDEX IDX_6E537C0CF60E2305 ON time_entry (deal_id)');
        $this->addSql('CREATE INDEX IDX_6E537C0CA76ED395 ON time_entry (user_id)');
        $this->addSql('CREATE INDEX IDX_6E537C0C2989F1FD ON time_entry (invoice_id)');
        $this->addSql('CREATE INDEX IDX_6E537C0CB03A8386 ON time_entry (created_by_id)');
        $this->addSql('CREATE INDEX IDX_6E537C0C99049ECE ON time_entry (modified_by_id)');
        $this->addSql('ALTER TABLE quote ADD COLUMN credited_invoice_id BLOB DEFAULT NULL REFERENCES quote (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE quote ADD COLUMN reason CLOB DEFAULT NULL');
        $this->addSql('CREATE INDEX IDX_6B71CBF46A17B032 ON quote (credited_invoice_id)');
        $this->addSql('ALTER TABLE document_line ADD COLUMN product_id INTEGER DEFAULT NULL REFERENCES product (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_76A038654584665A ON document_line (product_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IDX_76A038654584665A');
        $this->addSql('ALTER TABLE document_line DROP COLUMN product_id');
        $this->addSql('DROP INDEX IDX_6B71CBF46A17B032');
        $this->addSql('ALTER TABLE quote DROP COLUMN reason');
        $this->addSql('ALTER TABLE quote DROP COLUMN credited_invoice_id');
        $this->addSql('DROP TABLE time_entry');
        $this->addSql('DROP TABLE task');
        $this->addSql('DROP TABLE deal');
        $this->addSql('DROP TABLE payment');
        $this->addSql('DROP TABLE stock_movement');
        $this->addSql('DROP TABLE expense');
        $this->addSql('DROP TABLE product');
        $this->addSql('DROP TABLE supplier');
    }
}
