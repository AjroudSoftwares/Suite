<?php

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\Invoice;
use App\Entity\Prospect;
use App\Entity\Quote;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class DocumentSendTest extends WebTestCase
{
    public function testAdminSendsAQuoteAndTheProspectOpensTheLink(): void
    {
        $browser = static::createClient();
        $browser->disableReboot();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($prospect = (new Prospect())->setUsername('ACME')->setEmail('acme@example.com'));
        $em->persist($quote = (new Quote())->setAmount(1500)->setDevise('TND')->setProspect($prospect));
        $em->flush();
        $this->assertSame('draft', $quote->getStatus());
        $browser->loginUser($em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));

        $browser->request('GET', '/admin/quote');
        $this->assertSelectorTextContains('tbody', 'Brouillon');
        $crawler = $browser->request('GET', '/admin/quote/action/send?id=' . $quote->getId()->toBase32() . '&back=/admin/quote');
        $this->assertSelectorTextContains('.admin-confirm', 'acme@example.com');
        $browser->submit($crawler->selectButton('Envoyer au client')->form(['locale' => 'en']));
        $this->assertResponseRedirects('/admin/quote');

        $email = $this->getMailerMessage();
        $this->assertSame('Your quote ' . $quote->getReference(), $email?->getSubject());
        preg_match('#href="(http://localhost/en/document/[^"]+)"#', (string) $email->getHtmlBody(), $match);
        $this->assertNotEmpty($match, 'signed link in the email');
        $link = html_entity_decode($match[1]);
        $em->clear();
        $this->assertSame('sent', $em->find(Quote::class, $quote->getId())->getStatus());

        // The prospect opens the link without an account (accepting it: modules/billing-pro).
        $browser->restart();
        $browser->request('GET', $link);
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h2', 'Quote');

        // A tampered link is refused.
        $browser->request('GET', str_replace('/en/document/', '/fr/document/', $link));
        $this->assertResponseStatusCodeSame(403);
    }

    public function testSendingAnOverdueInvoiceIsAReminder(): void
    {
        $browser = static::createClient();
        $browser->disableReboot();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($client = (new Prospect())->setUsername('Late Co')->setEmail('late@example.com'));
        $em->persist($invoice = (new Invoice())->setAmount(800)->setDevise('TND')->setProspect($client)->setDueDate(new DateTime('-10 days')));
        $em->flush();
        $browser->loginUser($em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));

        $crawler = $browser->request('GET', '/admin/invoice/action/send?id=' . $invoice->getId()->toBase32());
        $this->assertSelectorTextContains('.admin-confirm .text-danger', 'relance');
        $browser->submit($crawler->selectButton('Envoyer au client')->form(['locale' => 'en']));
        $this->assertSame('Reminder: invoice ' . $invoice->getReference() . ' awaiting payment', $this->getMailerMessage()?->getSubject());
    }

    public function testInvoiceStatuses(): void
    {
        $invoice = (new Invoice())->setAmount(10);
        $this->assertSame('draft', $invoice->getStatus());
        $invoice->setSentAt(new \DateTimeImmutable());
        $this->assertSame('sent', $invoice->getStatus());
        $invoice->setDueDate(new DateTime('yesterday'));
        $this->assertSame('overdue', $invoice->getStatus());
        $invoice->setPaid(true);
        $this->assertSame('paid', $invoice->getStatus());
    }
}
