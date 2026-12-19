<?php

namespace App\Tests\Application;

use AjroudSoftwares\AdminBundle\Import\ProfileStore;
use App\Entity\ExchangeProfile;
use App\Entity\Supplier;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/** app:exchange:export writes the file of a saved export profile (stored in exchange_profile). */
class ExchangeExportCommandTest extends KernelTestCase
{
    public function testRunsASavedExportProfile(): void
    {
        $kernel = self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist((new Supplier())->setName('Topnet')->setTaxId('1234567A'));
        $em->flush();
        static::getContainer()->get(ProfileStore::class)->save('supplier', ProfileStore::EXPORT, 'Accountant', [
            'columns' => [['path' => 'name', 'title' => 'Fournisseur'], ['path' => 'taxId', 'title' => 'MF']],
            'delimiter' => ';',
        ]);
        $this->assertNotNull($em->getRepository(ExchangeProfile::class)->findOneBy(['resource' => 'supplier', 'kind' => 'export', 'name' => 'Accountant']), 'kept in the database');

        $tester = new CommandTester((new Application($kernel))->find('app:exchange:export'));
        $tester->execute(['admin' => 'supplier']);
        $this->assertStringContainsString('Accountant', $tester->getDisplay(), 'lists the profiles');

        $tester->execute(['admin' => 'supplier', 'profile' => 'Accountant', '--output' => '-', '--search' => 'Topnet']);
        $tester->assertCommandIsSuccessful();
        $this->assertStringContainsString("Fournisseur;MF\nTopnet;1234567A\n", $tester->getDisplay());

        $tester->execute(['admin' => 'nope']);
        $this->assertSame(2, $tester->getStatusCode());
    }
}
