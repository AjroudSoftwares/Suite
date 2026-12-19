<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Accounting\VatSummary;
use App\Entity\Admin;
use App\Entity\Client;
use App\Entity\CreditNote;
use App\Entity\Expense;
use App\Entity\Invoice;
use App\Entity\Supplier;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** VAT summary: collected on sent invoices minus credit notes, deductible on expenses, the page and the dashboard. */
class VatSummaryTest extends WebTestCase
{
    public function testPeriods(): void
    {
        $now = new \DateTimeImmutable('2026-12-19');
        $this->assertSame(['2026-11', '2026-11-01', '2026-12-01'], $this->dates(VatSummary::period('', $now)));
        $this->assertSame(['2026-11', '2026-11-01', '2026-12-01'], $this->dates(VatSummary::period('nonsense', $now)));
        $this->assertSame(['2026-Q4', '2026-10-01', '2027-01-01'], $this->dates(VatSummary::period('2026-Q4', $now)));
        $this->assertSame(['2025', '2025-01-01', '2026-01-01'], $this->dates(VatSummary::period('2025', $now)));
    }

    public function testSummaryPageAndDashboard(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $client->loginUser($em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));

        $em->persist($customer = (new Client())->setUsername('Vat Client')->setEmail('vat@example.tn'));
        $em->persist($invoice = (new Invoice())->setProspect($customer)->setAmount(1000)->setTva(0.19)->setDevise('TND')->setSentAt(new \DateTimeImmutable('2026-11-05 10:00')));
        $em->persist((new Invoice())->setProspect($customer)->setAmount(500)->setTva(0.07)->setDevise('TND')->setSentAt(new \DateTimeImmutable('2026-11-06')));
        $em->persist((new Invoice())->setProspect($customer)->setAmount(50)->setTva(0.19)->setDevise('TND')); // a draft: left out
        $em->persist((new Invoice())->setProspect($customer)->setAmount(80)->setTva(0.19)->setDevise('TND')->setSentAt(new \DateTimeImmutable('2026-12-02'))); // next month
        $em->persist((new CreditNote())->setInvoice($invoice)->setAmount(100)->setTva(0.19)->setDevise('TND')->setSentAt(new \DateTimeImmutable('2026-11-20')));
        $em->persist($supplier = (new Supplier())->setName('Vat Supplier'));
        $em->persist((new Expense())->setSupplier($supplier)->setReference('V-1')->setCategory('hosting')->setAmount(200)->setTva(0.19)->setDate(new \DateTimeImmutable('2026-11-10')));
        $em->flush();

        $summary = static::getContainer()->get(VatSummary::class)->between(new \DateTimeImmutable('2026-11-01'), new \DateTimeImmutable('2026-12-01'));
        $tnd = $summary['TND'];
        $this->assertSame(['7' => ['base' => 500.0, 'vat' => 35.0], '19' => ['base' => 900.0, 'vat' => 171.0]], $tnd['collected']);
        $this->assertSame(['19' => ['base' => 200.0, 'vat' => 38.0]], $tnd['deductible']);
        $this->assertSame([206.0, 38.0, 168.0], [$tnd['collectedTotal'], $tnd['deductibleTotal'], $tnd['due']]);

        $client->request('GET', '/admin/vat?period=2026-11');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.card-header', '168,000 TND');

        $client->request('GET', '/admin/');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('a[href="/admin/vat"]');
    }

    /** @param array{value: string, from: \DateTimeImmutable, to: \DateTimeImmutable} $period */
    private function dates(array $period): array
    {
        return [$period['value'], $period['from']->format('Y-m-d'), $period['to']->format('Y-m-d')];
    }
}
