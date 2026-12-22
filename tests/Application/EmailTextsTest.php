<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\EmailText;
use App\Entity\Invoice;
use App\Entity\Prospect;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Paramètres → Email texts: an admin's subject and message replace the built-in ones, per language; empty brings them back. */
class EmailTextsTest extends WebTestCase
{
    public function testWrittenTextsAreSentAndEmptyRestoresTheBuiltInOnes(): void
    {
        $browser = static::createClient();
        $browser->disableReboot();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $browser->loginUser($em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));

        $crawler = $browser->request('GET', '/admin/settings/emails?lang=en');
        $this->assertResponseIsSuccessful();
        $this->assertSame('Your invoice %ref%', $crawler->filter('#invoice-subject')->attr('placeholder'), 'the built-in text, as a hint');
        $this->assertStringContainsString('/admin/settings/emails', $crawler->filter('nav, aside')->html(), 'in the menu');
        $browser->submit($crawler->filter('form.admin-card')->form(), [
            'texts[invoice][subject]' => 'Invoice %ref% from Olive',
            'texts[invoice][body]' => "Hello %client%,\r\nhere is %ref% (%total%).",
        ]);
        $this->assertResponseRedirects('/admin/settings/emails?lang=en');

        $em->persist($client = (new Prospect())->setUsername('Late Co')->setEmail('late@example.com'));
        $em->persist($invoice = (new Invoice())->setAmount(800)->setDevise('TND')->setProspect($client));
        $em->flush();
        $crawler = $browser->request('GET', '/admin/invoice/action/send?id=' . $invoice->getId()->toBase32());
        $browser->submit($crawler->selectButton('Envoyer au client')->form(['locale' => 'en']));
        $email = $this->getMailerMessage();
        $this->assertSame('Invoice ' . $invoice->getReference() . ' from Olive', $email?->getSubject());
        $this->assertStringContainsString('Hello Late Co,', (string) $email->getHtmlBody());

        // Another language keeps the built-in text.
        $crawler = $browser->request('GET', '/admin/settings/emails?lang=fr');
        $this->assertSame('', (string) $crawler->filter('#invoice-subject')->attr('value'));

        // Emptying the fields brings the built-in text back.
        $crawler = $browser->request('GET', '/admin/settings/emails?lang=en');
        $this->assertSame('Invoice %ref% from Olive', $crawler->filter('#invoice-subject')->attr('value'));
        $browser->submit($crawler->filter('form.admin-card')->form(), ['texts[invoice][subject]' => '', 'texts[invoice][body]' => '']);
        $this->assertSame(0, $em->getRepository(EmailText::class)->count([]));
    }

    public function testOnlyAdmins(): void
    {
        $browser = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $admin = $em->getRepository(Admin::class)->findOneBy(['username' => 'admin']);
        $em->persist($user = (new Admin())->setUsername('sales')->setEmail('sales@example.com')->setPassword((string) $admin?->getPassword())->setRoles(['ROLE_SALES']));
        $em->flush();
        $browser->loginUser($user);
        $browser->request('GET', '/admin/settings/emails');
        $this->assertResponseStatusCodeSame(403);
    }
}
