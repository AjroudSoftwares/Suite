<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Accounting\VatSummary;
use App\Service\Billing\SalesReport;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Sales reports (SalesReport): receivables by age, sales by client and by product for a period; each table as CSV. */
#[IsGranted('ADMIN_INVOICE_INDEX')]
final class ReportsController extends AbstractController
{
    public function __construct(private readonly SalesReport $report, private readonly TranslatorInterface $translator)
    {
    }

    #[Route(path: '/admin/reports', name: 'admin_reports', methods: ['GET'])]
    public function index(Request $request): Response
    {
        // This year by default: a sales ranking over one month says little.
        $value = $request->query->getString('period');
        $period = VatSummary::period($value !== '' ? $value : (new DateTimeImmutable())->format('Y'));
        $choices = VatSummary::choices();
        $csv = $request->query->getString('csv');
        if (\in_array($csv, ['aging', 'clients', 'products'], true)) {
            return $this->csv($csv, $period);
        }

        return $this->render('admin/reports/index.html.twig', [
            'period' => $period,
            'choices' => \in_array($period['value'], $choices, true) ? $choices : [$period['value'], ...$choices],
            'aging' => $this->report->aging(),
            'clients' => $this->report->byClient($period['from'], $period['to']),
            'products' => $this->report->byProduct($period['from'], $period['to']),
            'buckets' => $this->bucketLabels(),
        ]);
    }

    /** @param array{value: string, from: DateTimeImmutable, to: DateTimeImmutable} $period */
    private function csv(string $table, array $period): Response
    {
        $t = fn (string $key): string => $this->translator->trans('admin.reports.' . $key);
        $none = $t('none_client');
        $rows = [];
        if ($table === 'aging') {
            $rows[] = [$t('currency'), $t('client'), ...$this->bucketLabels(), $t('total')];
            foreach ($this->report->aging() as $currency => $aging) {
                foreach ($aging['rows'] as $row) {
                    $rows[] = [$currency, (string) ($row['client'] ?? $none), ...array_map(self::number(...), $row['buckets']), self::number($row['total'])];
                }
            }
        } elseif ($table === 'clients') {
            $rows[] = [$t('currency'), $t('client'), $t('invoices'), $t('amount'), $t('share')];
            foreach ($this->report->byClient($period['from'], $period['to']) as $currency => $sales) {
                foreach ($sales['rows'] as $row) {
                    $rows[] = [$currency, (string) ($row['client'] ?? $none), (string) $row['documents'], self::number($row['amount']), self::share($row['amount'], $sales['total'])];
                }
            }
        } else {
            $rows[] = [$t('currency'), $t('product'), $t('quantity'), $t('amount'), $t('share')];
            foreach ($this->report->byProduct($period['from'], $period['to']) as $currency => $sales) {
                foreach ($sales['rows'] as $row) {
                    $rows[] = [$currency, (string) ($row['product'] ?? $t('none_product')), self::number($row['quantity']), self::number($row['amount']), self::share($row['amount'], $sales['total'])];
                }
            }
        }
        $out = fopen('php://temp', 'r+');
        \assert($out !== false);
        fwrite($out, "\u{FEFF}");
        foreach ($rows as $row) {
            fputcsv($out, $row, escape: '');
        }
        rewind($out);
        $body = (string) stream_get_contents($out);
        fclose($out);
        $name = $table === 'aging' ? 'aging-' . date('Y-m-d') : $table . '-' . $period['value'];

        return new Response($body, Response::HTTP_OK, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $name . '.csv"',
        ]);
    }

    /** @return list<string> one label per aging bucket */
    private function bucketLabels(): array
    {
        $labels = [$this->translator->trans('admin.reports.bucket_current')];
        $from = 1;
        foreach (array_slice(SalesReport::BUCKETS, 1) as $limit) {
            $labels[] = $this->translator->trans('admin.reports.bucket_range', ['%from%' => $from, '%to%' => $limit]);
            $from = $limit + 1;
        }
        $labels[] = $this->translator->trans('admin.reports.bucket_over', ['%days%' => $from - 1]);

        return $labels;
    }

    /** Percentage of the total, one decimal. */
    private static function share(float $amount, float $total): string
    {
        return self::number(abs($total) > 0.0005 ? 100 * $amount / $total : 0.0, 1);
    }

    private static function number(float $value, int $decimals = 3): string
    {
        return number_format($value, $decimals, '.', '');
    }
}
