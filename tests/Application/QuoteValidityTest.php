<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\BillingSettings;
use App\Entity\Client;
use App\Entity\Quote;
use App\Service\Billing\DocumentSender;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Quote validity: the default from Paramètres → Billing, the expired status, the date on the document. */
class QuoteValidityTest extends WebTestCase
{
    public function testValidity(): void
    {
        $browser = static::createClient();
        $browser->disableReboot();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($client = (new Client())->setUsername('Olive Labs')->setLanguage('en')->setEmail('olive@example.com'));
        $em->persist($fresh = (new Quote())->setProspect($client)->setAmount(100)->setDevise('TND'));
        $em->persist($own = (new Quote())->setProspect($client)->setAmount(100)->setDevise('TND')->setValidUntil(new DateTimeImmutable('2030-06-30')));
        $em->flush();
        $this->assertSame((new DateTimeImmutable('today +30 days'))->format('Y-m-d'), $fresh->getValidUntil()?->format('Y-m-d'), '30 days by default');
        $this->assertSame('2030-06-30', $own->getValidUntil()?->format('Y-m-d'), 'its own date is kept');

        $admin = $em->getRepository(Admin::class)->findOneBy(['username' => 'admin']);
        \assert($admin instanceof Admin);
        $browser->loginUser($admin);
        $crawler = $browser->request('GET', '/admin/settings/billing');
        $browser->submit($crawler->filter('form.admin-card')->form(), ['quote_validity' => '0']);
        $this->assertSame(0, $em->getRepository(BillingSettings::class)->findOneBy([])?->getQuoteValidityDays());
        [$client, $fresh, $own] = [$em->find(Client::class, $client->getId()), $em->find(Quote::class, $fresh->getId()), $em->find(Quote::class, $own->getId())];
        \assert($client instanceof Client && $fresh instanceof Quote && $own instanceof Quote);
        $em->persist($open = (new Quote())->setProspect($client)->setAmount(100)->setDevise('TND'));
        $em->flush();
        $this->assertNull($open->getValidUntil(), '0: no validity date');

        $fresh->setSentAt(new DateTimeImmutable('-40 days'))->setValidUntil(new DateTimeImmutable('-10 days'));
        $own->setSentAt(new DateTimeImmutable('-1 day'));
        $em->flush();
        $this->assertSame(['expired', 'sent'], [$fresh->getStatus(), $own->getStatus()]);

        $url = static::getContainer()->get(DocumentSender::class)->url($own, 'en');
        $crawler = $browser->request('GET', $url);
        $this->assertStringContainsString('Valid until', $crawler->filter('body')->text());
        $crawler = $browser->request('GET', static::getContainer()->get(DocumentSender::class)->url($fresh, 'en'));
        $this->assertStringContainsString('This quote has expired', $crawler->filter('body')->text());
        $this->assertCount(0, $crawler->filter('form[action*="/accept"]'), 'an expired quote cannot be accepted online');

        $crawler = $browser->request('GET', '/admin/quote');
        $this->assertStringContainsString('Expiré', $crawler->filter('table')->text(), 'the status in the list (admin in French)');
    }
}
