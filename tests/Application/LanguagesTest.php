<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\Client;
use App\Entity\Invoice;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** The admin and documents in every language of the product, the public site in its own list (app.site_locales). */
class LanguagesTest extends WebTestCase
{
    public function testAPublicPageInALanguageTheSiteLacksOpensInOneItHas(): void
    {
        $browser = static::createClient();
        $browser->request('GET', '/de/contact?subject=Demo', server: ['HTTP_ACCEPT_LANGUAGE' => 'de,en;q=0.8']);
        $this->assertResponseRedirects('/en/contact?subject=Demo');
        $crawler = $browser->request('GET', '/en');
        $this->assertSame(['fr', 'en', 'ar', 'x-default'], $crawler->filter('link[hreflang]')->each(static fn ($link): ?string => $link->attr('hreflang')));

        // The login page is the admin's: staff see it in their language.
        $browser->request('GET', '/de/login');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('html[lang="de"]');
        $this->assertSelectorTextContains('main', 'Passwort');
    }

    public function testTheAdminAndAClientsDocumentsInItsLanguage(): void
    {
        $browser = static::createClient();
        $browser->disableReboot();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $browser->loginUser($em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
        foreach (['es' => 'Facturas', 'de' => 'Rechnungen', 'it' => 'Fatture', 'pt' => 'Faturas'] as $locale => $invoices) {
            $browser->request('GET', "/admin/invoice?_locale=$locale");
            $this->assertResponseIsSuccessful();
            $this->assertSelectorTextContains("html[lang=\"$locale\"] h1", $invoices);
        }
        $browser->request('GET', '/admin/invoice?_locale=fr');

        $em->persist($client = (new Client())->setUsername('Müller GmbH')->setEmail('info@mueller.example')->setLanguage('de'));
        $em->persist($invoice = (new Invoice())->setProspect($client)->setAmount(1500)->setTva(0.19)->setDevise('USD')->setDueDate(new \DateTime('+10 days')));
        $em->flush();
        $crawler = $browser->request('GET', '/admin/invoice/action/send?id=' . $invoice->idBase32());
        $this->assertSame('de', $crawler->filter('.admin-confirm select[name="locale"] option[selected]')->attr('value'), "the client's language is proposed");
        $browser->submit($crawler->filter('.admin-confirm form')->form());
        $email = $this->getMailerMessage();
        $this->assertNotNull($email);
        $this->assertEmailHeaderSame($email, 'Subject', 'Ihre Rechnung ' . $invoice->getReference());
        $body = html_entity_decode((string) $email->getHtmlBody());
        $this->assertStringContainsString("1.785,00\u{A0}$", $body);

        preg_match('#href="([^"]+/de/document/[^"]+)"#', $body, $link);
        $browser->request('GET', $link[1] ?? '');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('html[lang="de"] body', 'Zu zahlender Betrag');
    }
}
