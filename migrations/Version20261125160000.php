<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * On production run only this one (never "migrate": an older migration would switch SQLite back to WAL):
 *   php bin/console doctrine:migrations:execute --up 'DoctrineMigrations\Version20261125160000'
 */
final class Version20261125160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Articles (Insights)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE IF NOT EXISTS article (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, title VARCHAR(255) DEFAULT NULL, summary VARCHAR(300) DEFAULT NULL, content CLOB DEFAULT NULL, published_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, created_by_id INTEGER DEFAULT NULL, modified_by_id INTEGER DEFAULT NULL, CONSTRAINT FK_23A0E66B03A8386 FOREIGN KEY (created_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_23A0E6699049ECE FOREIGN KEY (modified_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IF NOT EXISTS IDX_23A0E66B03A8386 ON article (created_by_id)');
        $this->addSql('CREATE INDEX IF NOT EXISTS IDX_23A0E6699049ECE ON article (modified_by_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE article');
    }
}
