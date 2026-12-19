<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\DocumentLine;
use App\Entity\Invoice;
use App\Entity\Prospect;
use App\Entity\Quote;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Line items on quotes and invoices (docs/11-ai-and-launch-plan.md §3 B): totals, admin, printed page. */
final class DocumentLinesTest extends WebTestCase
{
    public function testTheAmountFollowsTheLines(): void
    {
        static::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($prospect = (new Prospect())->setUsername('ACME')->setEmail('acme@example.com'));
        $em->persist($typed = (new Quote())->setAmount(700)->setProspect($prospect));
        $em->persist($quote = (new Quote())->setAmount(1)->setTva(0.19)->setProspect($prospect)
            ->addLine((new DocumentLine())->setDescription('Design')->setQuantity(2)->setUnitPrice(300))
            ->addLine($second = (new DocumentLine())->setDescription('Hosting')->setQuantity(12)->setUnitPrice(10.5)));
        $em->flush();
        $this->assertSame(726.0, $quote->getAmount(), 'sum of the lines on creation');
        $this->assertSame(700.0, $typed->getAmount(), 'no lines: the amount typed in');

        $second->setUnitPrice(20);
        $em->flush();
        $this->assertSame(840.0, $quote->getAmount(), 'a line changed');

        // Added from its own form (the line dialog): not in the document's collection.
        $id = $quote->getId();
        $em->clear();
        $quote = $em->find(Quote::class, $id);
        $em->persist((new DocumentLine())->setDocument($quote)->setDescription('Training')->setUnitPrice(160));
        $em->flush();
        $em->clear();
        $quote = $em->find(Quote::class, $id);
        $this->assertSame(1000.0, $quote->getAmount());
        $this->assertSame(1190.0, $quote->getTotal(), 'VAT on the lines total');

        $quote->removeLine($quote->getLines()->first());
        $em->flush();
        $this->assertSame(400.0, $quote->getAmount(), 'a line removed');
    }

    public function testLinesInTheAdminAndOnThePrintedInvoice(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($prospect = (new Prospect())->setUsername('Printing Co')->setEmail('print@example.com'));
        $em->persist($invoice = (new Invoice())->setProspect($prospect)->setDevise('TND')
            ->addLine((new DocumentLine())->setDescription('Website maintenance')->setQuantity(3)->setUnit('mois')->setUnitPrice(250)));
        $em->flush();
        $client->loginUser($em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));

        $client->request('GET', '/admin/invoice/' . $invoice->idBase32());
        $this->assertResponseIsSuccessful();
        $this->assertAnySelectorTextContains('td', 'Website maintenance');
        $this->assertSelectorNotExists('.admin-sidebar a[href^="/admin/document-line"]', 'lines have no menu entry');

        $client->request('GET', '/admin/documents/' . $invoice->idBase32());
        $this->assertResponseIsSuccessful();
        $this->assertAnySelectorTextContains('td', 'Website maintenance');
        $this->assertAnySelectorTextContains('td', '3 mois');
    }
}
