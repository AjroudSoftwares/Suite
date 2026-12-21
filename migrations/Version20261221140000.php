<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Run from the admin (Paramètres → Migrations). Purchase orders (docs/13-business-next-plan.md step 9): two new
 * tables, nothing else changes; until it runs only the purchase order pages do not work.
 */
final class Version20261221140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Purchase orders and their lines (purchase_order, purchase_order_line)';
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable('purchase_order')) {
            return;
        }
        $this->addSql('CREATE TABLE purchase_order (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, number INTEGER NOT NULL, status VARCHAR(20) DEFAULT \'draft\' NOT NULL, date DATE NOT NULL, expected_date DATE DEFAULT NULL, received_at DATE DEFAULT NULL, tva DOUBLE PRECISION DEFAULT 0 NOT NULL, currency VARCHAR(3) DEFAULT \'TND\' NOT NULL, notes CLOB DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, supplier_id INTEGER NOT NULL, expense_id INTEGER DEFAULT NULL, created_by_id INTEGER DEFAULT NULL, modified_by_id INTEGER DEFAULT NULL, CONSTRAINT FK_21E210B22ADD6D8C FOREIGN KEY (supplier_id) REFERENCES supplier (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_21E210B2F395DB7B FOREIGN KEY (expense_id) REFERENCES expense (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_21E210B2B03A8386 FOREIGN KEY (created_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_21E210B299049ECE FOREIGN KEY (modified_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_21E210B296901F54 ON purchase_order (number)');
        $this->addSql('CREATE INDEX IDX_21E210B22ADD6D8C ON purchase_order (supplier_id)');
        $this->addSql('CREATE INDEX IDX_21E210B2F395DB7B ON purchase_order (expense_id)');
        $this->addSql('CREATE INDEX IDX_21E210B2B03A8386 ON purchase_order (created_by_id)');
        $this->addSql('CREATE INDEX IDX_21E210B299049ECE ON purchase_order (modified_by_id)');
        $this->addSql('CREATE TABLE purchase_order_line (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, description CLOB DEFAULT NULL, quantity DOUBLE PRECISION DEFAULT 1 NOT NULL, unit VARCHAR(20) DEFAULT NULL, unit_price DOUBLE PRECISION DEFAULT NULL, purchase_order_id INTEGER NOT NULL, product_id INTEGER DEFAULT NULL, CONSTRAINT FK_90D6D92BA45D7E6A FOREIGN KEY (purchase_order_id) REFERENCES purchase_order (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_90D6D92B4584665A FOREIGN KEY (product_id) REFERENCES product (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_90D6D92BA45D7E6A ON purchase_order_line (purchase_order_id)');
        $this->addSql('CREATE INDEX IDX_90D6D92B4584665A ON purchase_order_line (product_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE purchase_order_line');
        $this->addSql('DROP TABLE purchase_order');
    }
}
