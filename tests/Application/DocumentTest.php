<?php

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\Invoice;
use App\Entity\Prospect;
use App\Entity\Quote;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class DocumentTest extends WebTestCase
{
    public function testNumbersAreSequentialPerType(): void
    {
        static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($first = (new Invoice())->setAmount(10));
        $em->persist($quote = (new Quote())->setAmount(10));
        $em->flush();
        $em->persist($second = (new Invoice())->setAmount(20));
        $em->flush();

        $this->assertSame($first->getNumber() + 1, $second->getNumber());
        $this->assertSame(sprintf('FAC-%04d', $second->getNumber()), $second->getReference());
        $this->assertStringStartsWith('DEV-', $quote->getReference());

        // Documents from before numbering keep their id as reference.
        $first->setNumber(null);
        $this->assertSame($first->getId()->toBase32(), $first->getReference());
    }

    public function testPrintablePage(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($prospect = (new Prospect())->setUsername('ACME')->setEmail('acme@example.com'));
        $em->persist($invoice = (new Invoice())->setAmount(1000)->setTva(0)->setDevise('TND')->setProspect($prospect));
        $em->persist($quote = (new Quote())->setAmount(500)->setProspect($prospect));
        $em->flush();
        $client->loginUser($em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));

        $crawler = $client->request('GET', '/admin/documents/' . $invoice->getId()->toBase32());
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('title', 'Facture ' . $invoice->getReference() . ' - ACME');
        $this->assertSame('window.print()', $crawler->filter('.btn-print')->attr('onclick'));

        $client->request('GET', '/admin/documents/' . $quote->getId()->toRfc4122());
        $this->assertSelectorTextContains('h2', 'Devis');
        $this->assertSelectorTextContains('body', $quote->getReference());

        // The Print action leads here.
        $crawler = $client->request('GET', '/admin/quote/' . $quote->getId()->toBase32());
        $client->submit($crawler->filter('form[action*="/admin/quote/action/print"]')->form());
        $this->assertResponseRedirects('/admin/documents/' . $quote->getId()->toBase32());

        $client->request('GET', '/admin/documents/01ARZ3NDEKTSV4RRFFQ69G5FAV');
        $this->assertResponseStatusCodeSame(404);
    }

    public function testLoginRequired(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin/documents/01ARZ3NDEKTSV4RRFFQ69G5FAV');
        $this->assertResponseRedirects();
    }
}
