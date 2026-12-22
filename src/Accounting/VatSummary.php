<?php

declare(strict_types=1);

namespace App\Accounting;

use App\Entity\CreditNote;
use App\Entity\Expense;
use App\Entity\Invoice;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * VAT of a period, per currency and rate: collected on sent invoices (minus sent credit notes), deductible on expenses,
 * and the difference to declare. A document counts on its sending date (drafts are left out), an expense on its date.
 * A working summary for the accountant, not a tax return.
 *
 * @phpstan-type Rates array<string, array{base: float, vat: float}>
 * @phpstan-type Summary array{collected: Rates, deductible: Rates, collectedTotal: float, deductibleTotal: float, due: float}
 */
final readonly class VatSummary
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    /**
     * The period of a value like 2026-11 (month), 2026-Q4 (quarter) or 2026 (year); last month when empty or unreadable.
     *
     * @return array{value: string, from: DateTimeImmutable, to: DateTimeImmutable} from included, to excluded
     */
    public static function period(string $value, DateTimeImmutable $now = new DateTimeImmutable()): array
    {
        if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value, $m)) {
            $from = new DateTimeImmutable("$m[1]-$m[2]-01");

            return ['value' => $value, 'from' => $from, 'to' => $from->modify('+1 month')];
        }
        if (preg_match('/^(\d{4})-Q([1-4])$/', $value, $m)) {
            $from = new DateTimeImmutable(\sprintf('%s-%02d-01', $m[1], 3 * (int) $m[2] - 2));

            return ['value' => $value, 'from' => $from, 'to' => $from->modify('+3 months')];
        }
        if (preg_match('/^\d{4}$/', $value)) {
            $from = new DateTimeImmutable("$value-01-01");

            return ['value' => $value, 'from' => $from, 'to' => $from->modify('+1 year')];
        }
        $from = $now->modify('first day of last month')->setTime(0, 0);

        return ['value' => $from->format('Y-m'), 'from' => $from, 'to' => $from->modify('+1 month')];
    }

    /**
     * The periods offered in a menu: the last 13 months, the last 5 quarters, this year and last year.
     *
     * @return list<string>
     */
    public static function choices(DateTimeImmutable $now = new DateTimeImmutable()): array
    {
        $now = $now->modify('first day of this month');
        $choices = [];
        for ($month = $now; \count($choices) < 13; $month = $month->modify('-1 month')) {
            $choices[] = $month->format('Y-m');
        }
        for ($quarter = 0; $quarter < 5; ++$quarter) {
            $start = $now->modify(\sprintf('-%d months', 3 * $quarter));
            $choices[] = $start->format('Y') . '-Q' . (intdiv((int) $start->format('n') - 1, 3) + 1);
        }

        return array_values(array_unique([...$choices, $now->format('Y'), $now->modify('-1 year')->format('Y')]));
    }

    /** @return array<string, Summary> by currency */
    public function between(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        /** @var array<string, array{collected: Rates, deductible: Rates}> $rates */
        $rates = [];
        $add = static function (string $side, string $currency, float $rate, float $base) use (&$rates): void {
            $rates[$currency] ??= ['collected' => [], 'deductible' => []];
            $key = rtrim(rtrim(number_format(100 * $rate, 2, '.', ''), '0'), '.');
            $line = $rates[$currency][$side][$key] ?? ['base' => 0.0, 'vat' => 0.0];
            $rates[$currency][$side][$key] = ['base' => round($line['base'] + $base, 3), 'vat' => round($line['vat'] + $base * $rate, 3)];
        };
        foreach ([Invoice::class => 1, CreditNote::class => -1] as $class => $sign) {
            $documents = $this->em->createQuery("SELECT d FROM $class d WHERE d.sentAt >= :from AND d.sentAt < :to")
                ->setParameters(['from' => $from, 'to' => $to])->getResult();
            foreach ($documents as $document) {
                $add('collected', $document->getDevise() ?? 'TND', (float) $document->getTva(), $sign * (float) $document->getAmount());
            }
        }
        $expenses = $this->em->createQuery('SELECT e FROM ' . Expense::class . ' e WHERE e.date >= :from AND e.date < :to')
            ->setParameters(['from' => $from, 'to' => $to])->getResult();
        foreach ($expenses as $expense) {
            $add('deductible', $expense->getCurrency(), $expense->getTva(), (float) $expense->getAmount());
        }
        $summary = [];
        foreach ($rates as $currency => ['collected' => $collected, 'deductible' => $deductible]) {
            ksort($collected, \SORT_NUMERIC);
            ksort($deductible, \SORT_NUMERIC);
            $in = round(array_sum(array_column($collected, 'vat')), 3);
            $out = round(array_sum(array_column($deductible, 'vat')), 3);
            $summary[$currency] = ['collected' => $collected, 'deductible' => $deductible, 'collectedTotal' => $in, 'deductibleTotal' => $out, 'due' => round($in - $out, 3)];
        }
        ksort($summary);

        return $summary;
    }
}
