<?php

namespace App\Tests\Application;

use App\Entity\Admin;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class MigrationsTest extends WebTestCase
{
    public function testRunsPendingMigrationsButNeverTheSkippedOnes(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $client->loginUser($em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));

        // The test schema is built without migrations: all three are new, two must be skipped.
        $crawler = $client->request('GET', '/admin/settings/migrations');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.admin-card', 'Version20261125160000');
        $this->assertStringContainsString('WAL', $crawler->filter('.admin-card')->text());

        $client->submit($crawler->selectButton('Exécuter les migrations')->form());
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.alert-success', 'Ran Version20261125160000');
        $this->assertSelectorTextContains('.alert-success', 'Skipped Version20260315115314');
        $this->assertSelectorTextContains('.admin-card', 'La base est à jour');

        $executed = $em->getConnection()->fetchFirstColumn('SELECT version FROM doctrine_migration_versions');
        $this->assertNotContains('DoctrineMigrations\Version20260315115314', $executed, 'the skipped ones are not marked as run');
        $this->assertContains('DoctrineMigrations\Version20261125160000', $executed);
        $this->assertNotSame('wal', strtolower((string) $em->getConnection()->fetchOne('PRAGMA journal_mode')));
    }

    public function testRunNeedsCsrf(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $client->loginUser($em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
        $client->request('POST', '/admin/settings/migrations/run');
        $this->assertResponseStatusCodeSame(403);
    }
}
