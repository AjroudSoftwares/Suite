<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Run from the admin (Paramètres → Migrations). Purchase orders: when one was emailed, and how much of each line
 * arrived (partial deliveries). Until it runs only the purchase order pages do not work.
 */
final class Version20261222090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Purchase orders: sent date and received quantities';
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable('purchase_order') && !$schema->getTable('purchase_order')->hasColumn('sent_at')) {
            $this->addSql('ALTER TABLE purchase_order ADD COLUMN sent_at DATETIME DEFAULT NULL');
        }
        if ($schema->hasTable('purchase_order_line') && !$schema->getTable('purchase_order_line')->hasColumn('received')) {
            $this->addSql('ALTER TABLE purchase_order_line ADD COLUMN received DOUBLE PRECISION DEFAULT 0 NOT NULL');
            // 0.19.0 received whole orders only.
            $this->addSql('UPDATE purchase_order_line SET received = quantity WHERE purchase_order_id IN (SELECT id FROM purchase_order WHERE received_at IS NOT NULL)');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE purchase_order DROP COLUMN sent_at');
        $this->addSql('ALTER TABLE purchase_order_line DROP COLUMN received');
    }
}
