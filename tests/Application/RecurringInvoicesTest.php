<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\Client;
use App\Entity\DocumentLine;
use App\Entity\Invoice;
use App\Entity\RecurringInvoice;
use App\Event\TickEvent;
use App\Service\Billing\RecurringInvoices;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/** Recurring invoices: the "repeat" action, then the tick copies the template into a draft for the next period. */
class RecurringInvoicesTest extends WebTestCase
{
    public function testRepeatThenTick(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $client->loginUser($em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));

        $em->persist($customer = (new Client())->setUsername('Monthly Client')->setEmail('monthly@example.tn'));
        $template = (new Invoice())->setProspect($customer)->setTva(0.19)->setDevise('TND')->setSentAt(new \DateTimeImmutable('2026-11-01'));
        $template->setStartDate(new \DateTime('2026-11-01'));
        $template->setEndDate(new \DateTime('2026-11-30'));
        $template->setDueDate(new \DateTime('2026-11-15'));
        $template->addLine((new DocumentLine())->setDescription('Hosting')->setQuantity(1)->setUnitPrice(120));
        $em->persist($template);
        $em->flush();

        $crawler = $client->request('GET', '/admin/invoice/' . $template->idBase32());
        $this->assertResponseIsSuccessful();
        $client->submit($crawler->filter('form[action*="/admin/invoice/action/repeat"]')->form());
        $recurrence = $em->getRepository(RecurringInvoice::class)->findOneBy(['template' => $template]);
        $this->assertNotNull($recurrence);
        $this->assertResponseRedirects('/admin/recurring-invoice/' . $recurrence->getId() . '/edit');
        $this->assertSame(['month', '2026-12-01'], [$recurrence->getFrequency(), $recurrence->getNextDate()?->format('Y-m-d')]);

        $recurring = static::getContainer()->get(RecurringInvoices::class);
        $this->assertSame([], $recurring->due(new \DateTimeImmutable('2026-11-30 23:00')), 'not before its date');

        $tick = new TickEvent(new \DateTimeImmutable('2026-12-01 08:00'));
        static::getContainer()->get(EventDispatcherInterface::class)->dispatch($tick);
        $invoice = $recurrence->getLastInvoice();
        $this->assertNotNull($invoice);
        $this->assertContains(\sprintf('Recurring invoice %s created from %s.', $invoice->getReference(), $template->getReference()), $tick->reports());
        $this->assertNull($invoice->getSentAt(), 'a draft');
        $this->assertSame($customer->getId(), $invoice->getProspect()?->getId());
        $this->assertSame(['Hosting', 120.0], [$invoice->getLines()->first()->getDescription(), $invoice->getLines()->first()->getUnitPrice()]);
        $this->assertSame(['2026-12-01', '2026-12-30', '2026-12-15'], [$invoice->getStartDate()?->format('Y-m-d'), $invoice->getEndDate()?->format('Y-m-d'), $invoice->getDueDate()?->format('Y-m-d')]);
        $this->assertSame([1, '2027-01-01'], [$recurrence->getCreated(), $recurrence->getNextDate()?->format('Y-m-d')]);
        $this->assertSame([], $recurring->due(new \DateTimeImmutable('2026-12-01 09:00')), 'once per period');

        $client->request('GET', '/admin/recurring-invoice');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('main', $template->getReference());
    }
}
