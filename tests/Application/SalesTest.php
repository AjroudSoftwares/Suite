<?php

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\Client;
use App\Entity\Contact;
use App\Entity\Invoice;
use App\Entity\Meeting;
use App\Entity\Prospect;
use App\Entity\Quote;
use App\Entity\Service;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/** Request → prospect → client, quote → invoice, dashboard figures, data retention. */
class SalesTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->client->loginUser($this->em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
    }

    public function testFromRequestToClientWithItsQuotes(): void
    {
        $service = $this->em->getRepository(Service::class)->findOneBy([]);
        $contact = $this->request(new Contact(), 'Jane@Example.com');
        $meeting = $this->request((new Meeting())->setService($service), 'jane@example.com');

        $this->convert('contact', $contact->getId());
        $this->convert('meeting', $meeting->getId());
        $prospects = $this->em->getRepository(Prospect::class)->findBy(['email' => 'jane@example.com']);
        $this->assertCount(1, $prospects, 'one record per email');
        $this->assertStringContainsString('Hello there', $prospects[0]->getDescription());
        $this->assertStringNotContainsString('<p>', $prospects[0]->getDescription());

        $service = $this->em->find(Service::class, $service->getId());
        $quote = (new Quote())->setAmount(100)->setTva(0.19)->setDevise('TND')->setProspect($prospects[0])->addService($service);
        $this->em->persist($quote);
        $this->em->flush();
        $id = $prospects[0]->getId();
        $this->convert('prospect', $id);

        $this->em->clear();
        $client = $this->em->find(Client::class, $id);
        $this->assertInstanceOf(Client::class, $client);
        $this->assertNotNull($client->getCode());
        $this->assertCount(1, $client->getQuotes());
        $this->assertCount(1, $client->getMeetings());

        $this->convert('quote', $quote->getId()->toBase32());
        $this->em->clear();
        $invoice = $this->em->getRepository(Invoice::class)->findOneBy([]);
        $this->assertSame(119.0, $invoice->getTotal());
        $this->assertSame($id, $invoice->getProspect()->getId());
        $this->assertCount(1, $invoice->getServices());
        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
    }

    public function testConvertNeedsTheToken(): void
    {
        $contact = $this->request(new Contact(), 'x@example.com');
        $this->client->request('POST', '/admin/contact/action/to-prospect?id=' . $contact->getId(), ['_confirmed' => '1']);
        $this->assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/admin/contact/action/to-prospect?id=' . $contact->getId());
        $this->assertResponseIsSuccessful();
        $this->assertSame([], $this->em->getRepository(Prospect::class)->findBy(['email' => 'x@example.com']), 'opening the page changes nothing');
    }

    public function testDashboardShowsFigures(): void
    {
        $this->em->persist((new Invoice())->setAmount(50)->setTva(0)->setDevise('EUR')->setDueDate(new DateTime('-2 days')));
        $this->em->flush();

        $this->client->request('GET', '/admin/widget/unpaid');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.admin-stat-value', '1');
    }

    public function testContactFormIsFilledFromTheServicePage(): void
    {
        $service = $this->em->getRepository(Service::class)->findOneBy(['disabled' => false]);
        $crawler = $this->client->request('GET', '/fr/contact?service=' . $service->getId());

        $this->assertResponseIsSuccessful();
        $this->assertNotSame('', $crawler->filter('#contact_subject')->attr('value'));
        $this->assertSelectorExists('link[rel=canonical][href$="/fr/contact"]');
        $this->client->request('GET', '/fr/contact?service=nope');
        $this->assertResponseStatusCodeSame(400);
        $this->client->request('GET', '/fr/contact?service=99999');
        $this->assertResponseIsSuccessful();
    }

    public function testPurgeOnlyWithForceAndOnlyOldData(): void
    {
        $old = $this->request(new Contact(), 'old@example.com');
        $recent = $this->request(new Contact(), 'recent@example.com');
        $ids = [$old->getId(), $recent->getId()];
        $this->em->getConnection()->update('contact', ['created_at' => '2020-01-01 00:00:00'], ['id' => $ids[0]]);
        $command = new CommandTester((new Application(static::$kernel))->find('app:purge'));

        $command->execute(['months' => 36]);
        $this->assertStringContainsString('1 request(s)', $command->getDisplay());
        $this->em->clear();
        $this->assertNotNull($this->em->find(Contact::class, $ids[0]));

        $command->execute(['months' => 36, '--force' => true]);
        $this->em->clear();
        $this->assertNull($this->em->find(Contact::class, $ids[0]));
        $this->assertNotNull($this->em->find(Contact::class, $ids[1]));
    }

    private function request(Contact $contact, string $email): Contact
    {
        $contact->setName('Jane')->setEmail($email)->setSubject('ERP')->setMessage('<p>Hello there</p>');
        $this->em->persist($contact);
        $this->em->flush();

        return $contact;
    }

    private function convert(string $admin, int|string $id): void
    {
        $action = ['contact' => 'to-prospect', 'meeting' => 'to-prospect', 'prospect' => 'to-client', 'quote' => 'to-invoice'][$admin];
        $crawler = $this->client->request('GET', "/admin/$admin/action/$action?id=$id");
        $this->assertResponseIsSuccessful();
        $this->client->submit($crawler->filter('.admin-confirm form')->form());
        $this->assertResponseRedirects();
    }
}
