<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Run from the admin (Paramètres → Migrations). Email texts an admin writes in place of the built-in ones
 * (docs/13-business-next-plan.md step 21): one new table, nothing else changes.
 */
final class Version20261226090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Email texts written by an admin (email_text)';
    }

    public function up(Schema $schema): void
    {
        if (!$schema->hasTable('email_text')) {
            $this->addSql('CREATE TABLE email_text (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, kind VARCHAR(30) NOT NULL, locale VARCHAR(5) NOT NULL, subject VARCHAR(255) DEFAULT NULL, body CLOB DEFAULT NULL)');
            $this->addSql('CREATE UNIQUE INDEX email_text_kind_locale ON email_text (kind, locale)');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE email_text');
    }
}
