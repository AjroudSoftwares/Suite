<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Run from the admin (Paramètres → Migrations). */
final class Version20261201100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Billing: when a quote or invoice was sent to the client';
    }

    public function up(Schema $schema): void
    {
        if (!$schema->getTable('quote')->hasColumn('sent_at')) {
            $this->addSql('ALTER TABLE quote ADD COLUMN sent_at DATETIME DEFAULT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE quote DROP COLUMN sent_at');
    }
}
