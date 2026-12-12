<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260315114753 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {

        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE button (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, sticky_flash_id INTEGER DEFAULT NULL, url VARCHAR(255) DEFAULT NULL, type VARCHAR(255) DEFAULT NULL, label VARCHAR(255) DEFAULT NULL, CONSTRAINT FK_3A06AC3D7103DA28 FOREIGN KEY (sticky_flash_id) REFERENCES sticky_flash (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_3A06AC3D7103DA28 ON button (sticky_flash_id)');
        $this->addSql('CREATE TABLE "contact" (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, prospect_id INTEGER DEFAULT NULL, service_id INTEGER DEFAULT NULL, name VARCHAR(255) DEFAULT NULL, email VARCHAR(255) DEFAULT NULL, subject VARCHAR(255) DEFAULT NULL, message CLOB DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, discr VARCHAR(255) NOT NULL, dates CLOB DEFAULT NULL --(DC2Type:json)
        , confirm_date DATETIME DEFAULT NULL, notes CLOB DEFAULT NULL --(DC2Type:json)
        , CONSTRAINT FK_4C62E638D182060A FOREIGN KEY (prospect_id) REFERENCES prospect (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_4C62E638ED5CA9E6 FOREIGN KEY (service_id) REFERENCES service (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_4C62E638D182060A ON "contact" (prospect_id)');
        $this->addSql('CREATE INDEX IDX_4C62E638ED5CA9E6 ON "contact" (service_id)');
        $this->addSql('CREATE TABLE ext_translations (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, locale VARCHAR(8) NOT NULL, object_class VARCHAR(191) NOT NULL, field VARCHAR(32) NOT NULL, foreign_key VARCHAR(64) NOT NULL, content CLOB DEFAULT NULL)');
        $this->addSql('CREATE UNIQUE INDEX lookup_unique_idx ON ext_translations (foreign_key, locale, object_class, field)');
        $this->addSql('CREATE TABLE feed_category (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, created_by_id INTEGER DEFAULT NULL, modified_by_id INTEGER DEFAULT NULL, title VARCHAR(255) DEFAULT NULL, description VARCHAR(255) DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, CONSTRAINT FK_26998E66B03A8386 FOREIGN KEY (created_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_26998E6699049ECE FOREIGN KEY (modified_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_26998E66B03A8386 ON feed_category (created_by_id)');
        $this->addSql('CREATE INDEX IDX_26998E6699049ECE ON feed_category (modified_by_id)');
        $this->addSql('CREATE TABLE feed_provider (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, created_by_id INTEGER DEFAULT NULL, modified_by_id INTEGER DEFAULT NULL, link VARCHAR(255) DEFAULT NULL, important BOOLEAN DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, CONSTRAINT FK_B211E43BB03A8386 FOREIGN KEY (created_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_B211E43B99049ECE FOREIGN KEY (modified_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_B211E43BB03A8386 ON feed_provider (created_by_id)');
        $this->addSql('CREATE INDEX IDX_B211E43B99049ECE ON feed_provider (modified_by_id)');
        $this->addSql('CREATE TABLE feed_provider_feed_category (feed_provider_id INTEGER NOT NULL, feed_category_id INTEGER NOT NULL, PRIMARY KEY(feed_provider_id, feed_category_id), CONSTRAINT FK_935D421F1EDDD9E9 FOREIGN KEY (feed_provider_id) REFERENCES feed_provider (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_935D421F6C8ECA1 FOREIGN KEY (feed_category_id) REFERENCES feed_category (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_935D421F1EDDD9E9 ON feed_provider_feed_category (feed_provider_id)');
        $this->addSql('CREATE INDEX IDX_935D421F6C8ECA1 ON feed_provider_feed_category (feed_category_id)');
        $this->addSql('CREATE TABLE notification (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, title VARCHAR(255) DEFAULT NULL, description CLOB DEFAULT NULL, link VARCHAR(255) DEFAULT NULL, is_read BOOLEAN NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL)');
        $this->addSql('CREATE TABLE project (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, title VARCHAR(255) DEFAULT NULL, description VARCHAR(255) DEFAULT NULL, link VARCHAR(255) DEFAULT NULL, image VARCHAR(255) DEFAULT NULL, disabled BOOLEAN NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL)');
        $this->addSql('CREATE TABLE prospect (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, created_by_id INTEGER DEFAULT NULL, modified_by_id INTEGER DEFAULT NULL, username VARCHAR(255) DEFAULT NULL, email VARCHAR(255) DEFAULT NULL, description CLOB DEFAULT NULL, address VARCHAR(255) DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, discr VARCHAR(255) NOT NULL, code BLOB DEFAULT NULL --(DC2Type:ulid)
        , CONSTRAINT FK_C9CE8C7DB03A8386 FOREIGN KEY (created_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_C9CE8C7D99049ECE FOREIGN KEY (modified_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_C9CE8C7DB03A8386 ON prospect (created_by_id)');
        $this->addSql('CREATE INDEX IDX_C9CE8C7D99049ECE ON prospect (modified_by_id)');
        $this->addSql('CREATE TABLE prospect_service (prospect_id INTEGER NOT NULL, service_id INTEGER NOT NULL, PRIMARY KEY(prospect_id, service_id), CONSTRAINT FK_22D18A06D182060A FOREIGN KEY (prospect_id) REFERENCES prospect (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_22D18A06ED5CA9E6 FOREIGN KEY (service_id) REFERENCES service (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_22D18A06D182060A ON prospect_service (prospect_id)');
        $this->addSql('CREATE INDEX IDX_22D18A06ED5CA9E6 ON prospect_service (service_id)');
        $this->addSql('CREATE TABLE quote (id BLOB NOT NULL --(DC2Type:ulid)
        , prospect_id INTEGER DEFAULT NULL, created_by_id INTEGER DEFAULT NULL, modified_by_id INTEGER DEFAULT NULL, tva DOUBLE PRECISION DEFAULT NULL, amount DOUBLE PRECISION DEFAULT NULL, devise VARCHAR(255) DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, discr VARCHAR(255) NOT NULL, start_date DATE DEFAULT NULL, end_date DATE DEFAULT NULL, due_date DATE DEFAULT NULL, paid BOOLEAN DEFAULT NULL, PRIMARY KEY(id), CONSTRAINT FK_6B71CBF4D182060A FOREIGN KEY (prospect_id) REFERENCES prospect (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_6B71CBF4B03A8386 FOREIGN KEY (created_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_6B71CBF499049ECE FOREIGN KEY (modified_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_6B71CBF4D182060A ON quote (prospect_id)');
        $this->addSql('CREATE INDEX IDX_6B71CBF4B03A8386 ON quote (created_by_id)');
        $this->addSql('CREATE INDEX IDX_6B71CBF499049ECE ON quote (modified_by_id)');
        $this->addSql('CREATE TABLE quote_service (quote_id BLOB NOT NULL --(DC2Type:ulid)
        , service_id INTEGER NOT NULL, PRIMARY KEY(quote_id, service_id), CONSTRAINT FK_E723256DB805178 FOREIGN KEY (quote_id) REFERENCES quote (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_E723256ED5CA9E6 FOREIGN KEY (service_id) REFERENCES service (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_E723256DB805178 ON quote_service (quote_id)');
        $this->addSql('CREATE INDEX IDX_E723256ED5CA9E6 ON quote_service (service_id)');
        $this->addSql('CREATE TABLE service (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, created_by_id INTEGER DEFAULT NULL, modified_by_id INTEGER DEFAULT NULL, title VARCHAR(255) DEFAULT NULL, description CLOB DEFAULT NULL, images CLOB DEFAULT NULL --(DC2Type:json)
        , disabled BOOLEAN DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, CONSTRAINT FK_E19D9AD2B03A8386 FOREIGN KEY (created_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_E19D9AD299049ECE FOREIGN KEY (modified_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_E19D9AD2B03A8386 ON service (created_by_id)');
        $this->addSql('CREATE INDEX IDX_E19D9AD299049ECE ON service (modified_by_id)');
        $this->addSql('CREATE TABLE signed (id BLOB NOT NULL --(DC2Type:ulid)
        , invoice_id BLOB DEFAULT NULL --(DC2Type:ulid)
        , created_by_id INTEGER DEFAULT NULL, modified_by_id INTEGER DEFAULT NULL, expiration_date DATE DEFAULT NULL, content CLOB DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, PRIMARY KEY(id), CONSTRAINT FK_1EBBD8C32989F1FD FOREIGN KEY (invoice_id) REFERENCES quote (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_1EBBD8C3B03A8386 FOREIGN KEY (created_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_1EBBD8C399049ECE FOREIGN KEY (modified_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_1EBBD8C32989F1FD ON signed (invoice_id)');
        $this->addSql('CREATE INDEX IDX_1EBBD8C3B03A8386 ON signed (created_by_id)');
        $this->addSql('CREATE INDEX IDX_1EBBD8C399049ECE ON signed (modified_by_id)');
        $this->addSql('CREATE TABLE sticky_flash (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, label VARCHAR(255) DEFAULT NULL, header VARCHAR(255) DEFAULT NULL, content CLOB DEFAULT NULL, disabled BOOLEAN DEFAULT NULL)');
        $this->addSql('CREATE TABLE "user" (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, created_by_id INTEGER DEFAULT NULL, modified_by_id INTEGER DEFAULT NULL, username VARCHAR(180) NOT NULL, roles CLOB NOT NULL --(DC2Type:json)
        , password VARCHAR(255) NOT NULL, email VARCHAR(255) DEFAULT NULL, is_confirmed BOOLEAN DEFAULT NULL, is_active BOOLEAN DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, discr VARCHAR(255) NOT NULL, CONSTRAINT FK_8D93D649B03A8386 FOREIGN KEY (created_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_8D93D64999049ECE FOREIGN KEY (modified_by_id) REFERENCES "user" (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_8D93D649F85E0677 ON "user" (username)');
        $this->addSql('CREATE INDEX IDX_8D93D649B03A8386 ON "user" (created_by_id)');
        $this->addSql('CREATE INDEX IDX_8D93D64999049ECE ON "user" (modified_by_id)');
        $this->addSql('CREATE TABLE messenger_messages (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, body CLOB NOT NULL, headers CLOB NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL --(DC2Type:datetime_immutable)
        , available_at DATETIME NOT NULL --(DC2Type:datetime_immutable)
        , delivered_at DATETIME DEFAULT NULL --(DC2Type:datetime_immutable)
        )');
        $this->addSql('CREATE INDEX IDX_75EA56E0FB7336F0 ON messenger_messages (queue_name)');
        $this->addSql('CREATE INDEX IDX_75EA56E0E3BD61CE ON messenger_messages (available_at)');
        $this->addSql('CREATE INDEX IDX_75EA56E016BA31DB ON messenger_messages (delivered_at)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE button');
        $this->addSql('DROP TABLE "contact"');
        $this->addSql('DROP TABLE ext_translations');
        $this->addSql('DROP TABLE feed_category');
        $this->addSql('DROP TABLE feed_provider');
        $this->addSql('DROP TABLE feed_provider_feed_category');
        $this->addSql('DROP TABLE notification');
        $this->addSql('DROP TABLE project');
        $this->addSql('DROP TABLE prospect');
        $this->addSql('DROP TABLE prospect_service');
        $this->addSql('DROP TABLE quote');
        $this->addSql('DROP TABLE quote_service');
        $this->addSql('DROP TABLE service');
        $this->addSql('DROP TABLE signed');
        $this->addSql('DROP TABLE sticky_flash');
        $this->addSql('DROP TABLE "user"');
        $this->addSql('DROP TABLE messenger_messages');
    }
}
