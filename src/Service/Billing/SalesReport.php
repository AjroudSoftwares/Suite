<?php

declare(strict_types=1);

namespace App\Service\Billing;

use App\Entity\AbstractProspect;
use App\Entity\AbstractQuote;
use App\Entity\Client;
use App\Entity\CreditNote;
use App\Entity\Invoice;
use App\Entity\Product;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Sales reports (ReportsController), per currency, amounts never converted:
 * - aging: what clients still owe on sent invoices, by how late it is (not due yet, 1–30, 31–60, 61–90, over 90 days);
 * - by client and by product: sales of a period before tax, sent invoices minus sent credit notes, each counted on its
 *   sending date like the VAT summary. A document without lines counts under "without product".
 *
 * @phpstan-type AgingRow array{client: ?AbstractProspect, resource: string, buckets: array<int, float>, total: float}
 * @phpstan-type Aging array{rows: list<AgingRow>, buckets: array<int, float>, total: float}
 * @phpstan-type ClientRow array{client: ?AbstractProspect, resource: string, documents: int, amount: float}
 * @phpstan-type ProductRow array{product: ?Product, quantity: float, amount: float}
 */
final readonly class SalesReport
{
    /** Upper bound (days late) of each aging bucket; the last bucket has none. */
    public const BUCKETS = [0, 30, 60, 90];

    public function __construct(private EntityManagerInterface $em)
    {
    }

    /** @return array<string, Aging> by currency */
    public function aging(DateTimeImmutable $today = new DateTimeImmutable('today')): array
    {
        $empty = array_fill(0, \count(self::BUCKETS) + 1, 0.0);
        /** @var array<string, array{rows: array<array-key, AgingRow>, buckets: array<int, float>, total: float}> $result */
        $result = [];
        /** @var list<Invoice> $invoices */
        $invoices = $this->em->createQuery('SELECT i FROM ' . Invoice::class . ' i WHERE i.Paid = false AND i.sentAt IS NOT NULL')->getResult();
        foreach ($invoices as $invoice) {
            $balance = $invoice->getBalance();
            if ($balance <= 0.0005) {
                continue;
            }
            $currency = (string) $invoice->getDevise();
            $client = $invoice->getProspect();
            $key = $client?->getId() !== null ? (string) $client->getId() : '';
            $result[$currency] ??= ['rows' => [], 'buckets' => $empty, 'total' => 0.0];
            $result[$currency]['rows'][$key] ??= ['client' => $client, 'resource' => self::resource($client), 'buckets' => $empty, 'total' => 0.0];
            $bucket = self::bucket(self::daysLate($invoice->getDueDate(), $today));
            $result[$currency]['rows'][$key]['buckets'][$bucket] += $balance;
            $result[$currency]['rows'][$key]['total'] += $balance;
            $result[$currency]['buckets'][$bucket] += $balance;
            $result[$currency]['total'] += $balance;
        }
        foreach ($result as $currency => $aging) {
            $rows = array_values($aging['rows']);
            // The most worrying first: the most owed in the oldest buckets.
            usort($rows, static fn (array $a, array $b): int => array_reverse($b['buckets']) <=> array_reverse($a['buckets']));
            $result[$currency]['rows'] = $rows;
        }
        /** @var array<string, Aging> $result */
        ksort($result);

        return $result;
    }

    /** @return array<string, array{rows: list<ClientRow>, total: float}> by currency, biggest client first */
    public function byClient(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        /** @var array<string, array<array-key, ClientRow>> $result */
        $result = [];
        foreach ($this->documents($from, $to) as [$document, $sign]) {
            $currency = (string) $document->getDevise();
            $client = $document->getProspect();
            $key = $client?->getId() !== null ? (string) $client->getId() : '';
            $result[$currency][$key] ??= ['client' => $client, 'resource' => self::resource($client), 'documents' => 0, 'amount' => 0.0];
            $result[$currency][$key]['documents'] += (int) ($sign > 0);
            $result[$currency][$key]['amount'] += $sign * ($document->getAmount() ?? 0.0);
        }

        return self::ranked($result);
    }

    /** @return array<string, array{rows: list<ProductRow>, total: float}> by currency, best seller first */
    public function byProduct(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        /** @var array<string, array<array-key, ProductRow>> $result */
        $result = [];
        foreach ($this->documents($from, $to) as [$document, $sign]) {
            $currency = (string) $document->getDevise();
            if ($document->getLines()->isEmpty()) {
                $result[$currency][''] ??= ['product' => null, 'quantity' => 0.0, 'amount' => 0.0];
                $result[$currency]['']['amount'] += $sign * ($document->getAmount() ?? 0.0);
                continue;
            }
            foreach ($document->getLines() as $line) {
                $product = $line->getProduct();
                $key = $product?->getId() !== null ? (string) $product->getId() : '';
                $result[$currency][$key] ??= ['product' => $product, 'quantity' => 0.0, 'amount' => 0.0];
                $result[$currency][$key]['quantity'] += $sign * $line->getQuantity();
                $result[$currency][$key]['amount'] += $sign * $line->getTotal();
            }
        }

        return self::ranked($result);
    }

    /** Index of the aging bucket for that many days late. */
    public static function bucket(int $daysLate): int
    {
        foreach (self::BUCKETS as $index => $limit) {
            if ($daysLate <= $limit) {
                return $index;
            }
        }

        return \count(self::BUCKETS);
    }

    private static function daysLate(?DateTimeInterface $due, DateTimeImmutable $today): int
    {
        if ($due === null) {
            return 0;
        }
        $due = DateTimeImmutable::createFromInterface($due)->setTime(0, 0);

        return $due < $today ? (int) $due->diff($today)->days : 0;
    }

    /**
     * Sent invoices (+1) and sent credit notes (-1) of the period.
     *
     * @return iterable<array{AbstractQuote, int}>
     */
    private function documents(DateTimeImmutable $from, DateTimeImmutable $to): iterable
    {
        foreach ([Invoice::class => 1, CreditNote::class => -1] as $class => $sign) {
            $documents = $this->em->createQuery('SELECT d FROM ' . $class . ' d WHERE d.sentAt >= :from AND d.sentAt < :to')
                ->setParameters(['from' => $from, 'to' => $to])->getResult();
            /** @var list<AbstractQuote> $documents */
            foreach ($documents as $document) {
                yield [$document, $sign];
            }
        }
    }

    private static function resource(?AbstractProspect $client): string
    {
        return $client instanceof Client ? 'client' : 'prospect';
    }

    /**
     * Rows sorted by amount, with the total, per currency (the share of each row is amount / total).
     *
     * @template T of array{amount: float}
     *
     * @param array<string, array<array-key, T>> $result
     *
     * @return array<string, array{rows: list<T>, total: float}>
     */
    private static function ranked(array $result): array
    {
        $ranked = [];
        foreach ($result as $currency => $rows) {
            $rows = array_values($rows);
            usort($rows, static fn (array $a, array $b): int => $b['amount'] <=> $a['amount']);
            $ranked[(string) $currency] = ['rows' => $rows, 'total' => (float) array_sum(array_column($rows, 'amount'))];
        }
        ksort($ranked);

        return $ranked;
    }
}
