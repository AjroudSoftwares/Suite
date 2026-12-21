<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Run from the admin (Paramètres → Migrations) or with app:migrate. The language a prospect or client reads: what its
 * documents, reminders and invitations are sent in. Read by the client pages of 0.25.0, so it is run before that code.
 */
final class Version20261224120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Language of prospects and clients';
    }

    public function up(Schema $schema): void
    {
        if (!$schema->getTable('prospect')->hasColumn('language')) {
            $this->addSql('ALTER TABLE prospect ADD COLUMN language VARCHAR(5) DEFAULT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE prospect DROP COLUMN language');
    }
}
