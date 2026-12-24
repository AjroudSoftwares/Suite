<?php

declare(strict_types=1);

namespace App\Service\Billing;

use App\Entity\AbstractProspect;
use App\Entity\CreditNote;
use App\Entity\Invoice;
use App\Entity\Payment;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;

/**
 * A client's statement of account (StatementController) for a period, per currency: the balance brought forward, then
 * each sent invoice (debit), sent credit note and payment (credit) by date with the running balance, and the balance
 * at the end. Drafts are left out; amounts with tax, never converted.
 *
 * @phpstan-type Line array{date: DateTimeInterface, kind: string, reference: string, debit: float, credit: float, balance: float, due: ?DateTimeInterface}
 * @phpstan-type Statement array{opening: float, lines: list<Line>, debit: float, credit: float, closing: float}
 */
final readonly class ClientStatement
{
    /**
     * The period asked for as Y-m-d strings (the statement page, its link): this year to today by default, in order.
     *
     * @return array{DateTimeImmutable, DateTimeImmutable} first and last day, both included
     */
    public static function period(string $from, string $to): array
    {
        $date = static fn (string $value): ?DateTimeImmutable => DateTimeImmutable::createFromFormat('!Y-m-d', $value) ?: null;
        $first = $date($from) ?? new DateTimeImmutable('first day of january this year midnight');
        $last = $date($to) ?? new DateTimeImmutable('today');

        return $last < $first ? [$last, $first] : [$first, $last];
    }

    public function __construct(private EntityManagerInterface $em)
    {
    }

    /** @return array<string, Statement> by currency */
    public function of(AbstractProspect $client, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        /** @var array<string, list<array{date: DateTimeInterface, kind: string, reference: string, debit: float, credit: float, due: ?DateTimeInterface}>> $moves */
        $moves = [];
        /** @var list<Invoice> $invoices */
        $invoices = $this->em->createQuery('SELECT i FROM ' . Invoice::class . ' i WHERE i.prospect = :client AND i.sentAt IS NOT NULL AND i.sentAt < :to')
            ->setParameters(['client' => $client, 'to' => $to])->getResult();
        foreach ($invoices as $invoice) {
            $currency = (string) $invoice->getDevise();
            $moves[$currency][] = ['date' => $invoice->getSentAt(), 'kind' => 'invoice', 'reference' => $invoice->getReference(), 'debit' => $invoice->getTotal(), 'credit' => 0.0, 'due' => $invoice->getDueDate()];
        }
        /** @var list<CreditNote> $notes */
        $notes = $this->em->createQuery('SELECT c FROM ' . CreditNote::class . ' c WHERE c.prospect = :client AND c.sentAt IS NOT NULL AND c.sentAt < :to')
            ->setParameters(['client' => $client, 'to' => $to])->getResult();
        foreach ($notes as $note) {
            $moves[(string) $note->getDevise()][] = ['date' => $note->getSentAt(), 'kind' => 'credit_note', 'reference' => $note->getReference(), 'debit' => 0.0, 'credit' => $note->getTotal(), 'due' => null];
        }
        /** @var list<Payment> $payments */
        $payments = $this->em->createQuery('SELECT p, i FROM ' . Payment::class . ' p JOIN p.invoice i WHERE i.prospect = :client AND p.date < :to')
            ->setParameters(['client' => $client, 'to' => $to])->getResult();
        foreach ($payments as $payment) {
            $invoice = $payment->getInvoice();
            if ($invoice === null || $payment->getDate() === null) {
                continue;
            }
            $moves[(string) $invoice->getDevise()][] = ['date' => $payment->getDate(), 'kind' => 'payment', 'reference' => $invoice->getReference(), 'debit' => 0.0, 'credit' => $payment->getAmount(), 'due' => null];
        }

        $statements = [];
        foreach ($moves as $currency => $list) {
            usort($list, static fn (array $a, array $b): int => [$a['date'], $a['credit'] > 0] <=> [$b['date'], $b['credit'] > 0]);
            $statement = ['opening' => 0.0, 'lines' => [], 'debit' => 0.0, 'credit' => 0.0, 'closing' => 0.0];
            $balance = 0.0;
            foreach ($list as $move) {
                $balance += $move['debit'] - $move['credit'];
                if ($move['date'] < $from) {
                    $statement['opening'] = $balance;
                    continue;
                }
                $statement['lines'][] = $move + ['balance' => $balance];
                $statement['debit'] += $move['debit'];
                $statement['credit'] += $move['credit'];
            }
            $statement['closing'] = $balance;
            if ($statement['lines'] !== [] || abs($balance) > 0.0005) {
                $statements[(string) $currency] = $statement;
            }
        }
        ksort($statements);

        return $statements;
    }
}
