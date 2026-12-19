<?php

declare(strict_types=1);

namespace App\Service\Billing;

use App\Entity\DocumentLine;
use App\Entity\Invoice;
use App\Entity\Notification;
use App\Entity\RecurringInvoice;
use App\Event\TickEvent;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Recurring invoices: on each hourly tick, every active recurrence whose next date has come gets a new draft invoice,
 * a copy of its template (client, rate, currency, services, lines) with the dates of the next period, and the admins
 * a notification. One invoice per recurrence and tick, so a late tick catches up one period an hour, never in a burst.
 */
#[AsEventListener]
final readonly class RecurringInvoices
{
    public function __construct(
        private EntityManagerInterface $em,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
    ) {
    }

    public function __invoke(TickEvent $event): void
    {
        try {
            $due = $this->due($event->now);
        } catch (\Throwable $exception) { // table not created yet: Paramètres → Migrations
            $event->report('Recurring invoices skipped: ' . $exception->getMessage());

            return;
        }
        foreach ($due as $recurrence) {
            $invoice = $this->create($recurrence);
            $event->report(\sprintf('Recurring invoice %s created from %s.', $invoice->getReference(), (string) $recurrence->getTemplate()));
        }
    }

    /** @return list<RecurringInvoice> active, next date reached */
    public function due(\DateTimeImmutable $now): array
    {
        /** @var list<RecurringInvoice> */
        return $this->em->createQuery('SELECT r FROM ' . RecurringInvoice::class . ' r WHERE r.active = true AND r.nextDate <= :today ORDER BY r.nextDate ASC')
            ->setParameter('today', $now->setTime(0, 0), 'date_immutable')
            ->getResult();
    }

    /** The next invoice of a recurrence, saved as a draft; the recurrence moves one period ahead. */
    public function create(RecurringInvoice $recurrence): Invoice
    {
        $template = $recurrence->getTemplate() ?? throw new \LogicException('A recurrence needs a template invoice.');
        $previous = $recurrence->getLastInvoice() ?? $template;
        $next = $recurrence->getNextDate() ?? new \DateTimeImmutable('today');
        $invoice = (new Invoice())
            ->setProspect($template->getProspect())
            ->setTva($template->getTva())
            ->setDevise($template->getDevise())
            ->setAmount($template->getAmount());
        foreach ($template->getServices() as $service) {
            $invoice->addService($service);
        }
        foreach ($template->getLines() as $line) {
            $invoice->addLine((new DocumentLine())
                ->setProduct($line->getProduct())
                ->setPosition($line->getPosition())
                ->setDescription($line->getDescription())
                ->setQuantity($line->getQuantity())
                ->setUnit($line->getUnit())
                ->setUnitPrice($line->getUnitPrice()));
        }
        $start = $previous->getStartDate() ? $recurrence->after($previous->getStartDate()) : $next;
        $invoice->setStartDate(\DateTime::createFromImmutable($start));
        $invoice->setEndDate(\DateTime::createFromImmutable($previous->getEndDate() ? $recurrence->after($previous->getEndDate()) : $recurrence->after($start)->modify('-1 day')));
        if ($previous->getDueDate()) {
            $invoice->setDueDate(\DateTime::createFromImmutable($recurrence->after($previous->getDueDate())));
        }
        $this->em->persist($invoice);
        $recurrence->setLastInvoice($invoice)->setCreated($recurrence->getCreated() + 1)->setNextDate($recurrence->after($next));
        $this->em->flush(); // numbers the invoice, the notification links to it
        $this->em->persist(new Notification(
            $this->translator->trans('admin.recurring.notification', ['%invoice%' => $invoice->getReference()]),
            (string) $template->getProspect(),
            $this->urls->generate('ajroud_admin_invoice_edit', ['id' => $invoice->getId()]),
        ));
        $this->em->flush();

        return $invoice;
    }
}
