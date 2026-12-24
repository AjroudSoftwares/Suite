<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\Client;
use App\Entity\CreditNote;
use App\Entity\Invoice;
use App\Entity\Payment;
use App\Service\Billing\ClientStatement;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** A client's statement of account: balance brought forward, sent documents and payments with the running balance. */
class ClientStatementTest extends WebTestCase
{
    public function testStatement(): void
    {
        $browser = static::createClient();
        $browser->disableReboot();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($client = (new Client())->setUsername('Olive Labs')->setLanguage('en'));
        $em->persist($before = (new Invoice())->setProspect($client)->setDevise('TND')->setAmount(100)->setSentAt(new DateTimeImmutable('2025-01-15')));
        $em->persist((new Payment())->setInvoice($before)->setAmount(60)->setDate(new DateTimeImmutable('2025-02-05'))->setMethod('transfer'));
        $em->persist($during = (new Invoice())->setProspect($client)->setDevise('TND')->setAmount(200)->setSentAt(new DateTimeImmutable('2025-03-01')));
        $em->persist((new CreditNote())->setProspect($client)->setDevise('TND')->setAmount(50)->setSentAt(new DateTimeImmutable('2025-03-10')));
        $em->persist((new Invoice())->setProspect($client)->setDevise('TND')->setAmount(999)->setSentAt(new DateTimeImmutable('2025-04-15')));
        $em->persist((new Invoice())->setProspect($client)->setDevise('TND')->setAmount(500));
        $em->flush();

        $s = static::getContainer()->get(ClientStatement::class)->of($client, new DateTimeImmutable('2025-02-01'), new DateTimeImmutable('2025-04-01'))['TND'];
        $this->assertEqualsWithDelta(100.0, $s['opening'], 0.001);
        $this->assertSame(['payment', 'invoice', 'credit_note'], array_column($s['lines'], 'kind'), 'by date; later and draft invoices left out');
        $this->assertEqualsWithDelta([40.0, 240.0, 190.0], array_column($s['lines'], 'balance'), 0.001);
        $this->assertEqualsWithDelta(200.0, $s['debit'], 0.001);
        $this->assertEqualsWithDelta(110.0, $s['credit'], 0.001);
        $this->assertEqualsWithDelta(190.0, $s['closing'], 0.001);

        $admin = $em->getRepository(Admin::class)->findOneBy(['username' => 'admin']);
        \assert($admin instanceof Admin);
        $browser->loginUser($admin);
        $this->assertStringContainsString('/admin/statement/client/' . $client->getId(), $browser->request('GET', '/admin/client/' . $client->getId())->filter('main')->html(), 'linked from the client page');
        $crawler = $browser->request('GET', '/admin/statement/client/' . $client->getId() . '?from=2025-02-01&to=2025-03-31');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h2', 'Statement of account', "in the client's language");
        $this->assertStringContainsString('Payment, invoice ' . $before->getReference(), $crawler->filter('table')->text());
        $this->assertStringNotContainsString('999', $crawler->filter('table')->text());

        $em->persist($user = (new Admin())->setUsername('reader')->setEmail('reader@example.com')->setPassword((string) $admin->getPassword())->setRoles(['ROLE_PODCAST_USER']));
        $em->flush();
        $browser->loginUser($user);
        $browser->request('GET', '/admin/statement/client/' . $client->getId());
        $this->assertResponseStatusCodeSame(403);
    }

    public function testEmailedAsSignedLink(): void
    {
        $browser = static::createClient();
        $browser->disableReboot();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($client = (new Client())->setUsername('Olive Labs')->setLanguage('en')->setEmail('olive@example.com'));
        $em->persist((new Invoice())->setProspect($client)->setDevise('TND')->setAmount(100)->setSentAt(new DateTimeImmutable('2025-01-15')));
        $em->persist($silent = (new Client())->setUsername('No Mail'));
        $em->flush();
        $admin = $em->getRepository(Admin::class)->findOneBy(['username' => 'admin']);
        \assert($admin instanceof Admin);
        $browser->loginUser($admin);

        $crawler = $browser->request('GET', '/admin/statement/client/' . $silent->getId());
        $this->assertSelectorTextContains('body', "Pas d'adresse email", 'no button without an address (French: no language set)');
        $this->assertCount(0, $crawler->selectButton('Envoyer à'));

        $crawler = $browser->request('GET', '/admin/statement/client/' . $client->getId() . '?from=2025-01-01&to=2025-12-31');
        $browser->submit($crawler->selectButton('Email to olive@example.com')->form());
        $email = $this->getMailerMessage();
        $this->assertSame('Your statement of account, 01/01/2025 – 31/12/2025', $email?->getSubject());
        $this->assertStringContainsString('olive@example.com', (string) $email->getHeaders()->get('To')?->getBodyAsString());
        $this->assertResponseRedirects('/admin/statement/client/' . $client->getId() . '?from=2025-01-01&to=2025-12-31&lang=en');
        $this->assertSelectorTextContains('.alert-success', 'olive@example.com', 'confirmed on the page', $browser->followRedirect());
        $this->assertSame(1, preg_match('~href="([^"]*/en/statement/' . $client->getId() . '[^"]*)"~', (string) $email->getHtmlBody(), $link), 'the link, in the language of the statement');
        $url = html_entity_decode($link[1]);

        $browser->restart();
        $crawler = $browser->request('GET', $url);
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('X-Robots-Tag', 'noindex');
        $this->assertStringContainsString('Invoice', $crawler->filter('table')->text());
        $this->assertCount(0, $crawler->filter('form'), 'no tools on the shared page');
        $this->assertResponseNotHasCookie('MOCKSESSID');

        $browser->request('GET', str_replace('2025-12-31', '2026-12-31', $url));
        $this->assertResponseStatusCodeSame(403, 'another period is not signed');
    }
}
