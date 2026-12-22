<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\Client;
use App\Entity\CreditNote;
use App\Entity\DocumentLine;
use App\Entity\Invoice;
use App\Entity\Payment;
use App\Entity\Product;
use App\Service\Billing\SalesReport;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Admin → Reports: receivables by age, sales by client and by product, as a page and as CSV. */
class SalesReportTest extends WebTestCase
{
    private KernelBrowser $browser;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->browser->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $now = new \DateTimeImmutable();
        $due = static fn (string $days): \DateTime => new \DateTime((new \DateTimeImmutable('today'))->modify($days)->format('Y-m-d'));
        $this->em->persist($client = (new Client())->setUsername('Olive Labs'));
        $this->em->persist($product = (new Product())->setName('Audit')->setUnitPrice(50));
        // Not due yet, sold with a product line: 2 × 50.
        $this->em->persist($notDue = (new Invoice())->setProspect($client)->setDevise('TND')->setSentAt($now)->setDueDate($due('+10 days')));
        $notDue->addLine((new DocumentLine())->setProduct($product)->setDescription('Audit')->setQuantity(2)->setUnitPrice(50));
        // 45 days late, 50 of 200 paid: 150 in the 31–60 bucket.
        $this->em->persist($late = (new Invoice())->setProspect($client)->setDevise('TND')->setAmount(200)->setSentAt($now)->setDueDate($due('-45 days')));
        $this->em->persist((new Payment())->setInvoice($late)->setAmount(50)->setDate($now)->setMethod('transfer'));
        $this->em->persist((new Invoice())->setProspect($client)->setDevise('TND')->setAmount(300)->setSentAt($now)->setPaid(true));
        $this->em->persist((new Invoice())->setProspect($client)->setDevise('TND')->setAmount(999));
        $this->em->persist((new CreditNote())->setProspect($client)->setDevise('TND')->setAmount(50)->setSentAt($now));
        $this->em->flush();
        $this->em->clear();
    }

    public function testBuckets(): void
    {
        foreach ([0 => 0, 1 => 1, 30 => 1, 31 => 2, 60 => 2, 90 => 3, 91 => 4, 400 => 4] as $days => $bucket) {
            $this->assertSame($bucket, SalesReport::bucket($days), $days . ' days');
        }
    }

    public function testFigures(): void
    {
        $report = static::getContainer()->get(SalesReport::class);
        $aging = $report->aging()['TND'];
        $row = $this->row($aging['rows']);
        $this->assertEqualsWithDelta([100.0, 0.0, 150.0, 0.0, 0.0], $row['buckets'], 0.001, 'paid invoices and drafts are left out');
        $this->assertEqualsWithDelta(250.0, $row['total'], 0.001);

        $year = new \DateTimeImmutable('first day of january this year midnight');
        $clients = $report->byClient($year, $year->modify('+1 year'))['TND'];
        $row = $this->row($clients['rows']);
        $this->assertEqualsWithDelta(550.0, $row['amount'], 0.001, '100 + 200 + 300 minus the credit note');
        $this->assertSame(3, $row['documents']);

        $products = $report->byProduct($year, $year->modify('+1 year'))['TND']['rows'];
        $audit = array_values(array_filter($products, static fn (array $r): bool => $r['product']?->getName() === 'Audit'))[0];
        $this->assertEqualsWithDelta(2.0, $audit['quantity'], 0.001);
        $this->assertEqualsWithDelta(100.0, $audit['amount'], 0.001);
    }

    public function testPageAndCsv(): void
    {
        $this->as('ROLE_SALES');
        $crawler = $this->browser->request('GET', '/admin/reports?_locale=en');
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Olive Labs', $crawler->filter('section[aria-labelledby="aging-title"]')->text());
        $this->assertStringContainsString('Audit', $crawler->filter('section[aria-labelledby="products-title"]')->text());
        $this->assertStringContainsString('/admin/reports', $crawler->filter('nav, aside')->html(), 'in the menu');

        $this->browser->request('GET', '/admin/reports?csv=clients&period=' . date('Y'));
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertMatchesRegularExpression('/TND,"?Olive Labs"?,3,550\.000/', (string) $this->browser->getInternalResponse()->getContent());

        $this->as('ROLE_PODCAST_USER', 'reader');
        $this->browser->request('GET', '/admin/reports');
        $this->assertResponseStatusCodeSame(403);
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return array<string, mixed>
     */
    private function row(array $rows): array
    {
        return array_values(array_filter($rows, static fn (array $r): bool => (string) $r['client'] === 'Olive Labs'))[0];
    }

    private function as(string $role, string $name = 'staff'): void
    {
        $admin = $this->em->getRepository(Admin::class)->findOneBy(['username' => 'admin']);
        \assert($admin instanceof Admin);
        $this->em->persist($user = (new Admin())->setUsername($name)->setEmail($name . '@example.com')->setPassword((string) $admin->getPassword())->setRoles([$role]));
        $this->em->flush();
        $this->browser->loginUser($user);
    }
}
