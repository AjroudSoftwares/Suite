<?php

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\Supplier;
use App\Export\DataExport;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Export everything: one zip with every resource as JSON and CSV, from Paramètres → Sauvegardes. */
class DataExportTest extends WebTestCase
{
    public function testExportEverythingFromTheBackupsPage(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist((new Supplier())->setName('Export «Test» Supplier'));
        $em->flush();
        $client->loginUser($em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));

        $crawler = $client->request('GET', '/admin/settings/backups');
        $this->assertResponseIsSuccessful();
        $client->submit($crawler->filter('form[action$="/export"] button')->form());
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('suite-export-', (string) $client->getResponse()->headers->get('Content-Disposition'));

        $file = (string) tempnam(sys_get_temp_dir(), 'zip');
        static::getContainer()->get(DataExport::class)->create($file);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($file));
        $this->assertNotFalse($zip->locateName('README.txt'));
        $suppliers = json_decode((string) $zip->getFromName('data/supplier.json'), true);
        $this->assertContains('Export «Test» Supplier', array_column($suppliers, 'name'));
        $this->assertStringContainsString('Export «Test» Supplier', (string) $zip->getFromName('data/supplier.csv'));
        $services = (string) $zip->getFromName('data/service.csv');
        $this->assertStringContainsString('title.fr', $services, 'translations as columns');
        $zip->close();
        unlink($file);
    }
}
