<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Accounting\Money;
use App\Entity\Admin;
use App\Entity\BillingSettings;
use App\Entity\Client;
use App\Entity\CreditNote;
use App\Entity\DocumentLine;
use App\Entity\Expense;
use App\Entity\Invoice;
use App\Entity\Payment;
use App\Entity\Supplier;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** Invoices as Tunisia wants them: millimes, stamp duty, the client's tax number, tax withheld by the client. */
class LocalInvoicingTest extends WebTestCase
{
    private KernelBrowser $browser;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->browser->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->browser->loginUser($this->em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
    }

    public function testAmountsKeepTheDecimalsOfTheirCurrency(): void
    {
        $this->assertSame([1.235, 1.23, 1.0, 1.23], [Money::round(1.2346, 'TND'), Money::round(1.2346, 'eur'), Money::round(1.2346, 'JPY'), Money::round(1.2346, null)]);
        $invoice = (new Invoice())->setAmount(1234.5)->setTva(0.19)->setDevise('TND');
        $this->assertSame([234.555, 1469.055], [$invoice->getTaxAmount(), $invoice->getTotal()]);
        $invoice->addLine($line = (new DocumentLine())->setDescription('Cable')->setQuantity(3)->setUnitPrice(0.415));
        $this->assertSame([1.245, 1.245], [$line->getTotal(), $invoice->getLinesTotal()]);
    }

    public function testTheSettingAddsTheStampToNewInvoicesOfItsCurrency(): void
    {
        $crawler = $this->browser->request('GET', '/admin/settings/billing');
        $this->assertResponseIsSuccessful();
        $form = $crawler->filter('#stamp-duty')->closest('form')?->form();
        $this->assertNotNull($form);
        $this->browser->submit($form, ['stamp_duty' => '-1', 'stamp_currency' => 'TND']);
        $this->assertNull($this->em->getRepository(BillingSettings::class)->findOneBy([]), 'refused');
        $this->browser->submit($form, ['stamp_duty' => '1.000', 'stamp_currency' => 'tnd']);
        $this->assertResponseRedirects('/admin/settings/billing');

        $this->em->persist($client = (new Client())->setUsername('Stamp Co')->setEmail('stamp@example.tn')->setTaxId('1234567/A/M/000'));
        $this->em->persist($invoice = (new Invoice())->setProspect($client)->setAmount(100)->setTva(0.19)->setDevise('TND'));
        $this->em->persist($abroad = (new Invoice())->setProspect($client)->setAmount(100)->setDevise('EUR'));
        $this->em->persist($exempt = (new Invoice())->setProspect($client)->setAmount(100)->setDevise('TND')->setStampDuty(0));
        $this->em->flush();
        $this->assertSame([120.0, 100.0, 100.0], [$invoice->getTotal(), $abroad->getTotal(), $exempt->getTotal()]);

        $this->browser->request('GET', '/admin/invoice/' . $invoice->getId());
        $this->assertResponseIsSuccessful();
        $url = static::getContainer()->get(UrlGeneratorInterface::class)->generate('admin_document', ['id' => $invoice->idBase32()]);
        $page = $this->browser->request('GET', $url)->filter('body')->text();
        $this->assertStringContainsString('Timbre fiscal', $page);
        $this->assertStringContainsString('1234567/A/M/000', $page);
        $this->assertMatchesRegularExpression('/120,000/', $page);

        $invoice = $this->em->find(Invoice::class, $invoice->getId()) ?? $invoice; // detached by the requests
        // The client keeps back 3 % and pays the rest: settled.
        foreach ([[116.43, 'transfer'], [3.57, 'withholding']] as [$amount, $method]) {
            $this->em->persist((new Payment())->setInvoice($invoice)->setDate(new \DateTimeImmutable())->setAmount($amount)->setMethod($method));
        }
        $this->em->flush();
        $this->assertTrue($invoice->isPaid());
    }

    public function testACreditNoteForEverythingSettlesTheInvoiceWithoutItsStamp(): void
    {
        $this->em->persist($client = (new Client())->setUsername('Cancelled Co')->setEmail('cancelled@example.tn'));
        $this->em->persist($invoice = (new Invoice())->setProspect($client)->setAmount(100)->setTva(0.19)->setDevise('TND')->setStampDuty(1));
        $this->em->flush();
        $this->em->persist((new CreditNote())->setInvoice($invoice)->setAmount(100)->setTva(0.19)->setDevise('TND'));
        $this->em->flush();
        $id = $invoice->getId();
        $this->em->clear();
        $invoice = $this->em->find(Invoice::class, $id);
        $this->assertTrue($invoice->isPaid());
        $this->assertSame(0.0, $invoice->getBalance());
    }

    public function testTheStampOfASupplierInvoiceIsPaidToo(): void
    {
        $expense = (new Expense())->setSupplier((new Supplier())->setName('Topnet'))->setDate(new \DateTimeImmutable())->setAmount(50)->setTva(0.19)->setStampDuty(1);
        $this->assertSame(60.5, $expense->getTotal());
    }
}
