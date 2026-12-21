<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\Client;
use App\Entity\Deal;
use App\Entity\Invoice;
use App\Entity\Payment;
use App\Entity\Quote;
use App\Entity\Task;
use App\Entity\TimeEntry;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** A client's page: what it owes and has open, its next tasks and its history, each part only for who may see it. */
class ClientOverviewTest extends WebTestCase
{
    private KernelBrowser $browser;
    private EntityManagerInterface $em;
    private Client $client;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->browser->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        $this->em->persist($this->client = (new Client())->setUsername('Olive Labs'));
        $this->em->persist($invoice = (new Invoice())->setProspect($this->client)->setAmount(1000)->setTva(0.19)->setDevise('EUR')
            ->setSentAt(new \DateTimeImmutable('-40 days'))->setDueDate(new \DateTime('-10 days')));
        $this->em->persist((new Payment())->setInvoice($invoice)->setAmount(500)->setDate(new \DateTimeImmutable('-5 days')));
        $this->em->persist((new Quote())->setProspect($this->client)->setAmount(200)->setDevise('EUR')->setSentAt(new \DateTimeImmutable('-2 days')));
        $this->em->persist((new Deal())->setTitle('Second site')->setProspect($this->client)->setAmount(1000)->setCurrency('EUR')->setStage('proposal')->setProbability(50));
        $this->em->persist((new Task())->setTitle('Call about the second site')->setProspect($this->client)->setDueAt(new \DateTimeImmutable('+1 day')));
        $this->em->persist((new TimeEntry())->setProspect($this->client)->setHours(3)->setDescription('Audit')->setBillable(true)->setDate(new \DateTimeImmutable()));
        $this->em->flush();
        $this->em->refresh($invoice);
    }

    public function testAdministratorsSeeEverything(): void
    {
        $this->browser->loginUser($this->em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
        $crawler = $this->browser->request('GET', '/admin/client/' . $this->client->getId() . '?_locale=en');
        $this->assertResponseIsSuccessful();

        $top = $crawler->filter('[aria-labelledby=overview-title]')->text();
        foreach (['Invoiced €1,190.00', 'Still owed €690.00', 'Overdue €690.00', 'Open quotes €200.00', 'Pipeline (weighted) €500.00', '3 h of billable time', 'Call about the second site'] as $text) {
            $this->assertStringContainsString($text, $top);
        }
        $history = $crawler->filter('[aria-labelledby=history-title] li')->each(static fn ($li): string => $li->text());
        $this->assertCount(5, $history, implode("\n", $history));
        $all = implode("\n", $history);
        $at = static fn (string $text): int|false => strpos($all, $text);
        foreach (['Deal opened: Second site', 'Added as a client: Olive Labs', 'Payment received', '€500.00'] as $text) {
            $this->assertStringContainsString($text, $all);
        }
        $this->assertTrue($at('Quote sent') < $at('Payment received') && $at('Payment received') < $at('Invoice sent'), 'newest first: ' . $all);
    }

    public function testSalesDoNotSeePayments(): void
    {
        $admin = $this->em->getRepository(Admin::class)->findOneBy(['username' => 'admin']);
        \assert($admin instanceof Admin);
        $this->em->persist($sales = (new Admin())->setUsername('sales')->setEmail('sales@example.com')->setPassword((string) $admin->getPassword())->setRoles(['ROLE_SALES']));
        $this->em->flush();
        $this->browser->loginUser($sales);

        $crawler = $this->browser->request('GET', '/admin/client/' . $this->client->getId() . '?_locale=en');
        $this->assertResponseIsSuccessful();
        $history = $crawler->filter('[aria-labelledby=history-title]')->text();
        $this->assertStringContainsString('Invoice sent', $history, 'sales may look at invoices');
        $this->assertStringNotContainsString('Payment received', $history);
    }
}
