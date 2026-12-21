<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Run from the admin (Paramètres → Migrations) or with app:migrate. The company's main currency (Paramètres → Billing):
 * the one new documents start with and the price list is in. Read by the code of 0.25.0, so it is run before it.
 */
final class Version20261224090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Main currency in the billing settings';
    }

    public function up(Schema $schema): void
    {
        if (!$schema->getTable('billing_settings')->hasColumn('currency')) {
            $this->addSql('ALTER TABLE billing_settings ADD COLUMN currency VARCHAR(3) DEFAULT \'TND\' NOT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE billing_settings DROP COLUMN currency');
    }
}
