<?php

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\Client;
use App\Entity\Deal;
use App\Entity\Invoice;
use App\Entity\ExchangeProfile;
use App\Entity\ExchangeRun;
use App\Entity\Expense;
use App\Entity\Prospect;
use App\Entity\Supplier;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** CSV import on the business admins (bundle importable()): a supplier list from another tool, then their expenses. */
class CsvImportTest extends WebTestCase
{
    public function testImportSuppliersThenExpenses(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $client->loginUser($em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));

        $this->import($client, 'supplier', "Nom;E-mail;Matricule fiscal\nTopnet;support@topnet.tn;1234567A\nOoredoo;;\n");
        $this->assertNotNull($em->getRepository(Supplier::class)->findOneBy(['name' => 'Topnet', 'taxId' => '1234567A']));

        $this->import($client, 'expense', "Date;Fournisseur;Référence;Catégorie;Montant HT;TVA\n31/12/2026;Topnet;F-1;Hébergement et cloud;\"1 200,500\";19\n2026-12-15;Ooredoo;F-2;hosting;45;19%\n");
        $expense = $em->getRepository(Expense::class)->findOneBy(['reference' => 'F-1']);
        $this->assertNotNull($expense);
        $this->assertSame('Topnet', $expense->getSupplier()?->getName(), 'relation by name');
        $this->assertSame('hosting', $expense->getCategory(), 'choice by its label');
        $this->assertEqualsWithDelta(1200.5, $expense->getAmount(), 0.001);
        $this->assertEqualsWithDelta(0.19, $expense->getTva(), 0.0001);
        $this->assertSame('2026-12-31', $expense->getDate()?->format('Y-m-d'));
    }

    /** A deal's client is a client or a prospect: found by name or by id, whichever it is. */
    public function testRelationToAParentClassByItsId(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $client->loginUser($em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
        $em->persist($acme = (new Client())->setUsername('Acme'));
        $em->persist($maybe = (new Prospect())->setUsername('Maybe'));
        $em->flush();

        $this->import($client, 'deal', "title;prospect\nOne;{$acme->getId()}\nTwo;{$maybe->getId()}\n");
        foreach (['One' => 'Acme', 'Two' => 'Maybe'] as $title => $name) {
            $this->assertSame($name, $em->getRepository(Deal::class)->findOneBy(['title' => $title])?->getProspect()?->getUsername());
        }
    }

    /** Profiles and the import history are kept in the database (exchange_profile, exchange_run), and an import can be undone. */
    public function testProfilesAndHistoryInTheDatabase(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $client->loginUser($em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
        $file = (string) tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($file, "Nom\nSupplier from a file\n");
        $form = $client->request('GET', '/admin/supplier/import')->filter('input[name="_step"][value="upload"]')->closest('form')->form();
        $form['file']->upload($file);
        $client->submit($form);
        unlink($file);
        $token = (string) $client->getCrawler()->filter('input[name="_token"]')->attr('value');
        $settings = ['fields' => ['name' => ['column' => 'Nom', 'rules' => 'upper']], 'mode' => 'create'];

        $client->request('POST', '/admin/supplier/import', ['_token' => $token, '_step' => 'profile_save', 'profile_name' => 'Old ERP', 'settings' => $settings]);
        $profile = $em->getRepository(ExchangeProfile::class)->findOneBy(['resource' => 'supplier', 'name' => 'Old ERP']);
        $this->assertNotNull($profile);
        $this->assertSame('upper', $profile->getSettings()['fields']['name']['rules']);

        $client->request('POST', '/admin/supplier/import', ['_token' => $token, '_step' => 'import', 'profile_name' => 'Old ERP', 'settings' => $settings]);
        $this->assertResponseRedirects('/admin/supplier');
        $this->assertNotNull($em->getRepository(Supplier::class)->findOneBy(['name' => 'SUPPLIER FROM A FILE']));
        $runs = $em->getRepository(ExchangeRun::class)->findBy(['resource' => 'supplier']);
        $this->assertCount(1, $runs);
        $this->assertSame('Old ERP', $runs[0]->toRun()->profile);

        $client->request('POST', '/admin/supplier/import', ['_token' => $token, '_step' => 'undo', 'run' => $runs[0]->getId()]);
        $this->assertResponseRedirects('/admin/supplier/import');
        $this->assertNull($em->getRepository(Supplier::class)->findOneBy(['name' => 'SUPPLIER FROM A FILE']));
        $em->clear();
        $this->assertNotNull($em->find(ExchangeRun::class, $runs[0]->getId())?->toRun()->undoneAt);
    }

    /** Invoices with lines from another tool: rows grouped by number, the first one fills the invoice; exported back line by line. */
    public function testInvoicesWithLines(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $client->loginUser($em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
        $em->persist((new Client())->setUsername('Lines Client')->setEmail('lines@example.tn'));
        $em->flush();

        $file = (string) tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($file, "N°;Client;Échéance;TVA;Désignation;Quantité;PU HT\n"
            . "F-100;lines@example.tn;2026-12-31;19;Website;1;1500\n"
            . ";;;;Hosting;12;\"20,5\"\n"
            . "F-101;lines@example.tn;;19;Logo;1;300\n"
            . "F-101;;;;Logo, bad quantity;abc;10\n");
        $form = $client->request('GET', '/admin/invoice/import')->filter('input[name="_step"][value="upload"]')->closest('form')->form();
        $form['file']->upload($file);
        $client->submit($form);
        unlink($file);
        $this->assertSelectorExists('select[name="settings[lines][field]"] option[value="lines"][selected]', 'line columns recognised');
        $token = (string) $client->getCrawler()->filter('input[name="_token"]')->attr('value');
        $settings = [
            'fields' => ['prospect' => ['column' => 'Client', 'rules' => 'find:email'], 'dueDate' => ['column' => 'Échéance', 'rules' => ''], 'tva' => ['column' => 'TVA', 'rules' => '']],
            'mode' => 'create',
            'lines' => ['field' => 'lines', 'group' => 'N°', 'map' => ['lines' => [
                'description' => ['column' => 'Désignation', 'rules' => ''],
                'quantity' => ['column' => 'Quantité', 'rules' => ''],
                'unitPrice' => ['column' => 'PU HT', 'rules' => ''],
            ]]],
        ];
        $client->request('POST', '/admin/invoice/import', ['_token' => $token, '_step' => 'check', 'settings' => $settings]);
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.alert', '1 lignes peuvent être importées, 2 ont un problème');
        $this->assertAnySelectorTextContains('.alert', '2 lignes.');
        $this->assertAnySelectorTextContains('td', 'Son document (ligne 4) a été refusé.');

        $client->request('POST', '/admin/invoice/import', ['_token' => $token, '_step' => 'import', 'settings' => $settings]);
        $em->clear();
        $invoices = $em->getRepository(Invoice::class)->findBy(['dueDate' => new \DateTime('2026-12-31')]);
        $this->assertCount(1, $invoices);
        $invoice = $invoices[0];
        $this->assertSame('Lines Client', $invoice->getProspect()?->getUsername());
        $this->assertSame(['Website', 'Hosting'], $invoice->getLines()->map(static fn ($line): ?string => $line->getDescription())->getValues());
        $this->assertSame([1, 2], $invoice->getLines()->map(static fn ($line): int => $line->getPosition())->getValues(), 'numbered in file order');
        $this->assertEqualsWithDelta(1746.0, $invoice->getAmount(), 0.001, 'the amount is the sum of the lines');

        $crawler = $client->request('GET', '/admin/invoice/export/custom');
        $client->request('POST', '/admin/invoice/export/custom', [
            '_token' => (string) $crawler->filter('input[name="_token"]')->attr('value'), '_step' => 'download',
            'settings' => ['format' => 'csv', 'delimiter' => ';', 'decimal' => ',', 'columns' => [
                ['position' => '1', 'path' => 'number', 'title' => 'N°'],
                ['position' => '2', 'path' => 'lines.description', 'title' => 'Item'],
                ['position' => '3', 'path' => 'lines.unitPrice', 'title' => 'Price'],
            ]],
        ]);
        $csv = (string) $client->getInternalResponse()->getContent();
        $number = $invoice->getNumber();
        $this->assertStringContainsString("$number;Website;1500\n$number;Hosting;20,5\n", $csv, 'one row per line');
    }

    private function import(\Symfony\Bundle\FrameworkBundle\KernelBrowser $client, string $admin, string $csv): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($file, $csv);
        $crawler = $client->request('GET', '/admin/' . $admin);
        $this->assertSelectorExists('a[href="/admin/' . $admin . '/import"]');
        $crawler = $client->request('GET', '/admin/' . $admin . '/import');
        $form = $crawler->filter('input[name="_step"][value="upload"]')->closest('form')->form();
        $form['file']->upload($file);
        $client->submit($form);
        $client->submit($client->getCrawler()->filter('button[value="check"]')->form(), ['_step' => 'check']);
        $this->assertSelectorTextContains('.alert', '0', 'no line with problems: ' . $client->getCrawler()->filter('.alert')->text());
        $client->submit($client->getCrawler()->filter('button[value="import"]')->form(), ['_step' => 'import']);
        $this->assertResponseRedirects('/admin/' . $admin);
        unlink($file);
    }
}
