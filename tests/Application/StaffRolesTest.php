<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\Attachment;
use App\Entity\Client;
use App\Entity\DocumentLine;
use App\Entity\Invoice;
use App\Entity\Quote;
use App\Service\Crm\LeadConverter;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** What a salesperson and an accountant open (ajroud_admin.access), and what stays with administrators. */
class StaffRolesTest extends WebTestCase
{
    private const array ADMIN_ONLY = ['/admin/user', '/admin/notifications', '/admin/logs', '/admin/settings/backups', '/admin/settings/billing', '/admin/settings/migrations', '/admin/settings/licence'];

    private KernelBrowser $browser;
    private EntityManagerInterface $em;
    private Quote $quote;
    private Invoice $invoice;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->em->persist($client = (new Client())->setUsername('Roles Co')->setEmail('roles@example.com'));
        $this->quote = (new Quote())->setDevise('EUR')->setTva(0.19)->setProspect($client);
        $this->quote->addLine((new DocumentLine())->setPosition(1)->setDescription('Audit')->setQuantity(2)->setUnit('day')->setUnitPrice(500));
        $this->invoice = (new Invoice())->setDevise('EUR')->setTva(0.19)->setProspect($client);
        $this->invoice->addLine((new DocumentLine())->setPosition(1)->setDescription('Setup')->setQuantity(1)->setUnitPrice(300));
        $this->em->persist($this->quote);
        $this->em->persist($this->invoice);
        $this->em->flush();
    }

    /**
     * @param list<string> $opened
     * @param list<string> $refused
     */
    #[DataProvider('pages')]
    public function testPages(string $role, array $opened, array $refused): void
    {
        $this->as($role);
        foreach ($opened as $url) {
            $this->browser->request('GET', $this->url($url));
            $this->assertResponseIsSuccessful("$role opens $url");
        }
        foreach ([...$refused, ...self::ADMIN_ONLY] as $url) {
            $this->browser->request('GET', $this->url($url));
            $this->assertResponseStatusCodeSame(403, "$role does not open $url");
        }
        $this->browser->request('GET', '/admin/');
        $this->assertResponseRedirects(message: 'no dashboard: the first admin of the role');
        $this->browser->followRedirect();
        $this->assertResponseIsSuccessful();
    }

    /** @return iterable<string, array{string, list<string>, list<string>}> */
    public static function pages(): iterable
    {
        yield 'sales' => ['ROLE_SALES',
            ['/admin/client', '/admin/client/new', '/admin/quote/new', '/admin/quote/{quote}/edit', '/admin/quote/{quote}', '/admin/invoice', '/admin/invoice/{invoice}', '/admin/documents/{quote}', '/admin/documents/{invoice}', '/admin/pipeline', '/admin/deal'],
            ['/admin/invoice/new', '/admin/invoice/{invoice}/edit', '/admin/invoice/{invoice}/delete', '/admin/invoice/action/send?id={invoice}', '/admin/quote/action/to-invoice?id={quote}', '/admin/expense', '/admin/payment', '/admin/supplier', '/admin/purchase-order', '/admin/vat']];
        yield 'accountant' => ['ROLE_ACCOUNTANT',
            ['/admin/invoice', '/admin/invoice/{invoice}/edit', '/admin/invoice/action/send?id={invoice}', '/admin/payment', '/admin/expense/new', '/admin/supplier', '/admin/purchase-order', '/admin/vat', '/admin/quote/{quote}', '/admin/documents/{quote}'],
            ['/admin/quote/new', '/admin/quote/{quote}/edit', '/admin/quote/action/send?id={quote}', '/admin/quote/action/to-invoice?id={quote}', '/admin/invoice/{invoice}/delete', '/admin/deal', '/admin/pipeline', '/admin/contact']];
    }

    public function testLinesFollowTheirDocument(): void
    {
        $this->as('ROLE_SALES');
        [$ofQuote, $ofInvoice] = [$this->quote->getLines()->first(), $this->invoice->getLines()->first()];
        \assert($ofQuote instanceof DocumentLine && $ofInvoice instanceof DocumentLine);

        $this->editDescription($ofQuote, 'Audit and report');
        $this->assertResponseRedirects();
        $this->editDescription($ofInvoice, 'Changed by sales');
        $this->assertResponseStatusCodeSame(403);
        $crawler = $this->browser->request('GET', '/admin/document-line/' . $ofInvoice->getId() . '/delete');
        $this->browser->submit($crawler->filter('form[method=post]')->last()->form());
        $this->assertResponseStatusCodeSame(403);

        $connection = static::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $this->assertSame('Audit and report', $connection->fetchOne('SELECT description FROM document_line WHERE id = ?', [$ofQuote->getId()]));
        $this->assertSame('Setup', $connection->fetchOne('SELECT description FROM document_line WHERE id = ?', [$ofInvoice->getId()]));
    }

    public function testAttachmentsFollowTheirRecord(): void
    {
        $this->em->persist($file = new Attachment('invoice', (string) $this->invoice->getId()?->toBase32(), 'signed.pdf', 'attachments/missing.pdf', 'application/pdf', 10));
        $this->em->persist($private = new Attachment('expense', '1', 'bill.pdf', 'attachments/missing-2.pdf', 'application/pdf', 10));
        $this->em->flush();
        $this->as('ROLE_SALES');

        $crawler = $this->browser->request('GET', $this->url('/admin/invoice/{invoice}'));
        $this->assertStringContainsString('signed.pdf', $crawler->filter('#attachments')->text());
        $this->assertCount(0, $crawler->filter('#attachments form'), 'an invoice is only looked at');
        $this->browser->request('GET', '/admin/attachments/' . $file->getId());
        $this->assertResponseStatusCodeSame(404, 'allowed, but the file is not there');
        $this->browser->request('GET', '/admin/attachments/' . $private->getId());
        $this->assertResponseStatusCodeSame(403);
        $crawler = $this->browser->request('GET', $this->url('/admin/quote/{quote}'));
        $this->assertCount(1, $crawler->filter('#attachments form[enctype]'), 'a quote is worked on');
    }

    public function testAnInvoiceMadeFromAQuoteKeepsItsLines(): void
    {
        $invoice = static::getContainer()->get(LeadConverter::class)->toInvoice($this->quote);
        $id = $invoice->getId();
        $this->em->clear();
        $invoice = $this->em->find(Invoice::class, $id);
        $this->assertNotNull($invoice);
        $this->assertCount(1, $invoice->getLines());
        $line = $invoice->getLines()->first();
        \assert($line instanceof DocumentLine);
        $this->assertSame(['Audit', 'day'], [$line->getDescription(), $line->getUnit()]);
        $this->assertEqualsWithDelta(1000, (float) $invoice->getAmount(), 0.001);
        $this->assertCount(1, $this->em->find(Quote::class, $this->quote->getId())?->getLines() ?? [], 'the quote keeps its own');
    }

    private function editDescription(DocumentLine $line, string $description): void
    {
        $crawler = $this->browser->request('GET', '/admin/document-line/' . $line->getId() . '/edit');
        $this->assertResponseIsSuccessful();
        $form = $crawler->filter('form:has([name="entity[description]"])')->form();
        $this->browser->submit($form, ['entity[description]' => $description]);
    }

    private function as(string $role): void
    {
        $admin = $this->em->getRepository(Admin::class)->findOneBy(['username' => 'admin']);
        \assert($admin instanceof Admin);
        $staff = (new Admin())->setUsername(strtolower($role))->setEmail(strtolower($role) . '@example.com')->setPassword((string) $admin->getPassword())->setRoles([$role]);
        $this->em->persist($staff);
        $this->em->flush();
        $this->browser->loginUser($staff);
    }

    private function url(string $url): string
    {
        return strtr($url, ['{quote}' => (string) $this->quote->getId()?->toBase32(), '{invoice}' => (string) $this->invoice->getId()?->toBase32()]);
    }
}
