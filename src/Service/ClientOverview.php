<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AbstractProspect;
use App\Entity\Client;
use App\Entity\CreditNote;
use App\Entity\Deal;
use App\Entity\Invoice;
use App\Entity\Meeting;
use App\Entity\Payment;
use App\Entity\Quote;
use App\Entity\Task;
use App\Entity\TimeEntry;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Everything about one client or prospect, for the top of its page: what it owes and has open, the next tasks
 * and what happened, newest first. Each part only when the user may open that admin (staff roles).
 */
final readonly class ClientOverview
{
    public const int EVENTS = 40;

    public function __construct(private EntityManagerInterface $em, private Security $security)
    {
    }

    /**
     * @return array{
     *     figures: list<array{currency: string, invoiced: float, due: float, overdue: float, quoted: float, pipeline: float}>,
     *     hours: float|null,
     *     tasks: list<Task>,
     *     events: list<array{date: \DateTimeInterface, kind: string, resource: string, record: object, amount: float|null, currency: string|null}>,
     *     more: bool
     * }
     */
    public function of(AbstractProspect $who): array
    {
        /** @var array<string, array<string, float>> $sums by figure, then currency */
        $sums = [];
        $events = [];
        $add = static function (?\DateTimeInterface $date, string $kind, string $resource, object $record, ?float $amount = null, ?string $currency = null) use (&$events): void {
            if ($date !== null) {
                $events[] = ['date' => $date, 'kind' => $kind, 'resource' => $resource, 'record' => $record, 'amount' => $amount, 'currency' => $currency];
            }
        };
        $figure = static function (?string $currency, string $key, float $value) use (&$sums): void {
            $sums[$key][(string) $currency] = ($sums[$key][(string) $currency] ?? 0.0) + $value;
        };
        $add($who->getCreatedAt(), $who instanceof Client ? 'client' : 'prospect', $who instanceof Client ? 'client' : 'prospect', $who);

        if ($this->can('invoice')) {
            foreach ($this->records(Invoice::class, $who) as $invoice) {
                \assert($invoice instanceof Invoice);
                $add($invoice->getSentAt() ?? $invoice->getCreatedAt(), $invoice->getSentAt() !== null ? 'invoice_sent' : 'invoice_draft', 'invoice', $invoice, $invoice->getTotal(), $invoice->getDevise());
                if ($invoice->getSentAt() === null) {
                    continue;
                }
                $figure($invoice->getDevise(), 'invoiced', $invoice->getTotal());
                if (!$invoice->isPaid()) {
                    $balance = max(0.0, $invoice->getBalance());
                    $figure($invoice->getDevise(), 'due', $balance);
                    if ($invoice->getStatus() === 'overdue') {
                        $figure($invoice->getDevise(), 'overdue', $balance);
                    }
                }
                if ($this->can('payment')) {
                    foreach ($invoice->getPayments() as $payment) {
                        $add($payment->getDate(), 'payment', 'payment', $payment, $payment->getAmount(), $invoice->getDevise());
                    }
                }
            }
        }
        if ($this->can('credit-note')) {
            foreach ($this->records(CreditNote::class, $who) as $note) {
                \assert($note instanceof CreditNote);
                $add($note->getSentAt() ?? $note->getCreatedAt(), $note->getSentAt() !== null ? 'credit_note_sent' : 'credit_note_draft', 'credit-note', $note, $note->getTotal(), $note->getDevise());
            }
        }
        if ($this->can('quote')) {
            foreach ($this->records(Quote::class, $who) as $quote) {
                \assert($quote instanceof Quote);
                $add($quote->getSentAt() ?? $quote->getCreatedAt(), $quote->getSentAt() !== null ? 'quote_sent' : 'quote_draft', 'quote', $quote, $quote->getTotal(), $quote->getDevise());
                $add($quote->getAcceptedAt(), 'quote_accepted', 'quote', $quote, $quote->getTotal(), $quote->getDevise());
                if ($quote->getStatus() === 'sent') {
                    $figure($quote->getDevise(), 'quoted', $quote->getTotal());
                }
            }
        }
        if ($this->can('deal')) {
            foreach ($this->records(Deal::class, $who) as $deal) {
                \assert($deal instanceof Deal);
                $add($deal->getCreatedAt(), 'deal', 'deal', $deal, $deal->getAmount(), $deal->getCurrency() ?: null);
                $add(\in_array($deal->getStage(), ['won', 'lost'], true) ? $deal->getClosedAt() : null, 'deal_'.$deal->getStage(), 'deal', $deal, $deal->getAmount(), $deal->getCurrency() ?: null);
                if ($deal->getClosedAt() === null && !\in_array($deal->getStage(), ['won', 'lost'], true)) {
                    $figure($deal->getCurrency(), 'pipeline', ($deal->getAmount() ?? 0) * ($deal->getProbability() ?? 0) / 100);
                }
            }
        }
        if ($this->can('meeting')) {
            foreach ($this->records(Meeting::class, $who) as $meeting) {
                \assert($meeting instanceof Meeting);
                $add($meeting->getConfirmDate() ?? ($meeting->getDates()[0] ?? null), 'meeting', 'meeting', $meeting);
            }
        }
        $tasks = [];
        if ($this->can('task')) {
            foreach ($this->records(Task::class, $who) as $task) {
                \assert($task instanceof Task);
                if ($task->isDone()) {
                    $add($task->getDoneAt(), 'task_done', 'task', $task);
                } else {
                    $tasks[] = $task;
                }
            }
            usort($tasks, static fn (Task $a, Task $b): int => [$a->getDueAt() === null, $a->getDueAt()] <=> [$b->getDueAt() === null, $b->getDueAt()]);
        }
        $hours = null;
        if ($this->can('time-entry')) {
            $hours = (float) $this->em->createQuery('SELECT SUM(t.hours) FROM '.TimeEntry::class.' t WHERE t.prospect = :who AND t.billable = true AND t.invoice IS NULL')
                ->setParameter('who', $who)->getSingleScalarResult();
        }

        usort($events, static fn (array $a, array $b): int => $b['date'] <=> $a['date']);
        $figures = [];
        foreach (array_unique([...array_keys($sums['invoiced'] ?? []), ...array_keys($sums['quoted'] ?? []), ...array_keys($sums['pipeline'] ?? [])]) as $currency) {
            $currency = (string) $currency;
            $figures[] = ['currency' => $currency, 'invoiced' => $sums['invoiced'][$currency] ?? 0.0, 'due' => $sums['due'][$currency] ?? 0.0, 'overdue' => $sums['overdue'][$currency] ?? 0.0, 'quoted' => $sums['quoted'][$currency] ?? 0.0, 'pipeline' => $sums['pipeline'][$currency] ?? 0.0];
        }
        usort($figures, static fn (array $a, array $b): int => $b['invoiced'] + $b['quoted'] <=> $a['invoiced'] + $a['quoted']);

        return ['figures' => $figures, 'hours' => $hours, 'tasks' => $tasks, 'events' => \array_slice($events, 0, self::EVENTS), 'more' => \count($events) > self::EVENTS];
    }

    private function can(string $resource): bool
    {
        return $this->security->isGranted('ADMIN_'.strtoupper(str_replace('-', '_', $resource)).'_INDEX');
    }

    /**
     * @param class-string $class
     *
     * @return list<object>
     */
    private function records(string $class, AbstractProspect $who): array
    {
        return $this->em->getRepository($class)->findBy(['prospect' => $who]);
    }
}
