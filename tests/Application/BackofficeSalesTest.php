<?php

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\Client;
use App\Entity\Contact;
use App\Entity\Invoice;
use App\Entity\Prospect;
use App\Entity\Quote;
use App\Entity\StickyFlash;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Sales and billing screens of the new admin (/backoffice): conversions, sending, money, children. */
class BackofficeSalesTest extends WebTestCase
{
    private KernelBrowser $browser;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->browser->loginUser($this->em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
    }

    public function testContactBecomesAProspect(): void
    {
        $this->em->persist($contact = (new Contact())->setName('Lead Co')->setEmail('lead@example.com')->setSubject('ERP'));
        $this->em->flush();

        $crawler = $this->browser->request('GET', '/admin/contact/action/to-prospect?id=' . $contact->getId());
        $this->assertSelectorTextContains('.admin-confirm', 'Convertir en prospect');
        $this->browser->submit($crawler->selectButton('Convertir en prospect')->form());
        $this->assertResponseRedirects();
        $this->assertMatchesRegularExpression('#^/admin/prospect/\d+/edit$#', (string) $this->browser->getResponse()->headers->get('Location'));
        $this->assertNotNull($this->em->getRepository(Prospect::class)->findOneBy(['email' => 'lead@example.com']));
    }

    public function testQuoteIsSentThenTurnedIntoAnInvoice(): void
    {
        $this->em->persist($prospect = (new Prospect())->setUsername('ACME')->setEmail('acme@example.com'));
        $this->em->persist($quote = (new Quote())->setAmount(1500)->setDevise('TND')->setProspect($prospect));
        $this->em->flush();
        $id = $quote->getId()->toBase32();

        $this->browser->request('GET', '/admin/quote');
        $this->assertSelectorTextContains('tbody', 'TND');
        $this->assertSelectorTextContains('tbody', '1');
        $this->assertSelectorTextContains('tbody', 'Brouillon');

        $crawler = $this->browser->request('GET', "/admin/quote/$id");
        $this->assertResponseIsSuccessful();
        $crawler = $this->browser->request('GET', "/admin/quote/action/send?id=$id");
        $this->browser->submit($crawler->selectButton('Envoyer au client')->form());
        $this->assertResponseRedirects();
        $this->assertSame('acme@example.com', array_key_first($this->getMailerMessage()?->getTo() ? [$this->getMailerMessage()->getTo()[0]->getAddress() => 1] : []));
        $this->em->clear();
        $this->assertSame('sent', $this->em->find(Quote::class, $quote->getId())->getStatus());

        $crawler = $this->browser->request('GET', "/admin/quote/action/to-invoice?id=$id");
        $this->browser->submit($crawler->selectButton('Créer la facture')->form());
        $location = (string) $this->browser->getResponse()->headers->get('Location');
        $this->assertMatchesRegularExpression('#^/admin/invoice/[0-9A-Z]{26}/edit$#', $location);
        $this->browser->followRedirect();
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('input[name="entity[amount]"][value="1500.00"]');
        $this->assertCount(1, $this->em->getRepository(Invoice::class)->findBy(['prospect' => $prospect]));

        $this->browser->request('GET', '/admin/prospect/' . $prospect->getId());
        $this->assertSelectorTextContains('.admin-detail', 'DEV-');
    }

    public function testAnnouncementButtons(): void
    {
        // Client invitations belong to the portal module: modules/portal/tests/PortalTest.php.
        $this->em->persist($flash = (new StickyFlash())->setHeader('Annonce test')->setLabel('info'));
        $this->em->flush();

        $crawler = $this->browser->request('GET', '/admin/sticky-flash/' . $flash->getId());
        $add = $crawler->filter('.admin-children a[href*="prefill"]');
        $this->assertStringContainsString('/admin/button/new?prefill%5BstickyFlash%5D=' . $flash->getId(), (string) $add->attr('href'));
        $this->browser->request('GET', (string) $add->attr('href'));
        $this->assertSelectorExists(\sprintf('select[name="entity[stickyFlash]"] option[value="%d"][selected]', $flash->getId()));
    }
}
