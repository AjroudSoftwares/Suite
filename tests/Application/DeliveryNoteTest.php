<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\Client;
use App\Entity\DeliveryNote;
use App\Entity\DocumentLine;
use App\Entity\Product;
use App\Entity\Quote;
use App\Entity\StockMovement;
use App\Service\Sales\DeliveryNotes;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Delivery notes: made from a quote with what is left to deliver, printed without prices, delivered once (stock out). */
class DeliveryNoteTest extends WebTestCase
{
    public function testFromQuoteToDelivery(): void
    {
        $browser = static::createClient();
        $browser->disableReboot();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($client = (new Client())->setUsername('Olive Labs')->setAddress('12 rue des Oliviers, Sfax'));
        $em->persist($router = (new Product())->setName('Router')->setUnit('pc')->setUnitPrice(320)->setStockTracked(true));
        $em->persist((new StockMovement())->setProduct($router)->setQuantity(10)->setReason('purchase')->setDate(new \DateTimeImmutable('-10 days')));
        $em->persist($quote = (new Quote())->setProspect($client)->setDevise('TND')
            ->addLine((new DocumentLine())->setProduct($router)->setDescription('Router')->setUnit('pc')->setQuantity(5)->setUnitPrice(320))
            ->addLine((new DocumentLine())->setDescription('Installation')->setQuantity(1)->setUnitPrice(150)));
        $em->flush();
        $admin = $em->getRepository(Admin::class)->findOneBy(['username' => 'admin']);
        \assert($admin instanceof Admin);
        $browser->loginUser($admin);

        // The quote's action makes a draft with every line, then opens it.
        $crawler = $browser->request('GET', '/admin/quote/action/delivery-note?id=' . $quote->getId()?->toBase32());
        if (!$browser->getResponse()->isRedirection()) {
            $browser->submit($crawler->filter('main form')->last()->form());
        }
        $this->assertMatchesRegularExpression('#^/admin/delivery-note/\d+/edit$#', (string) $browser->getResponse()->headers->get('Location'));
        $em->clear();
        [$quote, $router] = [$em->find(Quote::class, $quote->getId()), $em->find(Product::class, $router->getId())];
        \assert($quote instanceof Quote && $router instanceof Product);
        $note = $em->getRepository(DeliveryNote::class)->findOneBy(['document' => $quote->getId()]);
        \assert($note instanceof DeliveryNote);
        $this->assertSame([['Router', 5.0], ['Installation', 1.0]], array_map(static fn ($l): array => [$l->getLabel(), $l->getQuantity()], $note->getLines()->toArray()));
        $this->assertSame('draft', $note->getStatus());

        // Only 3 routers go today: the second note carries the rest.
        $note->getLines()->first()->setQuantity(3);
        $note->removeLine($note->getLines()->last());
        $em->flush();
        $notes = static::getContainer()->get(DeliveryNotes::class);
        $rest = $notes->fromDocument($quote);
        $this->assertSame([['Router', 2.0], ['Installation', 1.0]], array_map(static fn ($l): array => [$l->getLabel(), $l->getQuantity()], $rest?->getLines()->toArray() ?? []));

        $crawler = $browser->request('GET', '/admin/delivery-notes/' . $note->getId() . '/print');
        $em->clear();
        [$note, $router] = [$em->find(DeliveryNote::class, $note->getId()), $em->find(Product::class, $router->getId())];
        \assert($note instanceof DeliveryNote && $router instanceof Product);
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString($note->getReference(), $crawler->filter('h1 + p')->text());
        $this->assertStringContainsString('12 rue des Oliviers', $crawler->filter('.parties')->text());
        $this->assertStringNotContainsString('320', $crawler->filter('table')->text(), 'no prices');

        $this->assertSame(1, $notes->deliver($note));
        $this->assertSame(7.0, $router->getStock(), '10 in, 3 out');
        $this->assertSame('delivered', $note->getStatus());
        $this->expectException(\LogicException::class);
        $notes->deliver($note);
    }

    public function testAllDeliveredAndRoles(): void
    {
        $browser = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($client = (new Client())->setUsername('Olive Labs'));
        $em->persist($quote = (new Quote())->setProspect($client)->addLine((new DocumentLine())->setDescription('Audit')->setQuantity(1)->setUnitPrice(500)));
        $em->flush();
        $notes = static::getContainer()->get(DeliveryNotes::class);
        $this->assertNotNull($notes->fromDocument($quote));
        $this->assertNull($notes->fromDocument($quote), 'nothing left to deliver');

        $admin = $em->getRepository(Admin::class)->findOneBy(['username' => 'admin']);
        $em->persist($sales = (new Admin())->setUsername('seller')->setEmail('seller@example.com')->setPassword((string) $admin?->getPassword())->setRoles(['ROLE_SALES']));
        $em->persist($reader = (new Admin())->setUsername('reader')->setEmail('reader@example.com')->setPassword((string) $admin?->getPassword())->setRoles(['ROLE_PODCAST_USER']));
        $em->flush();
        $browser->loginUser($sales);
        $browser->request('GET', '/admin/delivery-note');
        $this->assertResponseIsSuccessful();
        $browser->loginUser($reader);
        $browser->request('GET', '/admin/delivery-note');
        $this->assertResponseStatusCodeSame(403);
    }
}
