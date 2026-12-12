<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260315115314 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Enable SQLite WAL mode';
    }

    // Disable transaction for PRAGMA
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('PRAGMA journal_mode = WAL');
        $this->addSql('PRAGMA synchronous = NORMAL');
        $this->addSql('PRAGMA cache_size = 10000');
        $this->addSql('PRAGMA foreign_keys = ON');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('PRAGMA journal_mode = DELETE');
    }
}
