<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Dashboard\ChartData;
use AjroudSoftwares\AdminBundle\Dashboard\DashboardBuilder;
use AjroudSoftwares\AdminBundle\Dashboard\DashboardInterface;
use App\Accounting\MainCurrency;
use App\Accounting\VatSummary;
use App\Entity\Expense;
use App\Entity\Invoice;
use App\Entity\Payment;
use App\Service\Crm\SalesFigures;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Home page of the admin: what needs attention, money in and out this month (in the currency most invoices use), the
 * VAT of last month, and invoicing and expenses over the last six months.
 */
final readonly class Dashboard implements DashboardInterface
{
    public function __construct(
        private SalesFigures $figures,
        private EntityManagerInterface $em,
        private VatSummary $vat,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
        private MainCurrency $currency,
    ) {
    }

    public function build(DashboardBuilder $dashboard): void
    {
        $dashboard->stat(
            'requests',
            'admin.dashboard.requests',
            fn (): int => $this->figures->newRequests(new DateTimeImmutable('-7 days')),
            previous: fn (): int => $this->figures->newRequests(new DateTimeImmutable('-14 days')) - $this->figures->newRequests(new DateTimeImmutable('-7 days')),
        )->icon('bi:envelope')->link('contact');
        $dashboard->stat('to_confirm', 'admin.dashboard.to_confirm', $this->figures->meetingsToConfirm(...))->icon('bi:calendar-event')->link('meeting');
        $dashboard->stat('prospects', 'admin.dashboard.prospects', $this->figures->prospects(...))->icon('bi:person-badge')->link('prospect');
        $dashboard->stat('unpaid', 'admin.dashboard.unpaid', fn (): int => array_sum(array_column($this->figures->unpaid(new DateTimeImmutable('today')), 'count')))
            ->icon('bi:receipt')->link('invoice');
        $currency = $this->mainCurrency();
        $month = new DateTimeImmutable('first day of this month midnight');
        $dashboard->stat('cash_in', 'admin.dashboard.cash_in', fn (): float => $this->received($month, $month->modify('+1 month'), $currency), previous: fn (): float => $this->received($month->modify('-1 month'), $month, $currency), format: 'money', currency: $currency)
            ->icon('bi:cash-coin')->link('payment');
        $dashboard->stat('expenses', 'admin.dashboard.expenses', fn (): float => $this->spent($month, $month->modify('+1 month'), $currency), previous: fn (): float => $this->spent($month->modify('-1 month'), $month, $currency), format: 'money', currency: $currency)
            ->icon('bi:wallet2')->link('expense');
        $dashboard->stat('vat_due', 'admin.dashboard.vat_due', fn (): float => $this->vat->between($month->modify('-1 month'), $month)[$currency]['due'] ?? 0.0, format: 'money', currency: $currency)
            ->icon('bi:percent')->link($this->urls->generate('admin_vat'))->cache(600);
        $dashboard->chart('invoiced', 'admin.dashboard.expenses_chart', $this->invoicedPerMonth(...))->width(8)->cache(600);
        $dashboard->table('latest_requests', 'admin.dashboard.latest_requests', admin: 'contact', limit: 6);
    }

    /** Invoiced amount (excl. tax) per month over the last six months, one series per currency. */
    private function invoicedPerMonth(): ChartData
    {
        $start = new DateTimeImmutable('first day of -5 months midnight');
        $months = [];
        for ($month = $start; $month <= new DateTimeImmutable(); $month = $month->modify('+1 month')) {
            $months[$month->format('Y-m')] = 0.0;
        }
        $totals = [];
        $invoices = $this->em->createQuery('SELECT i FROM ' . Invoice::class . ' i WHERE i.createdAt >= :start')->setParameter('start', $start)->getResult();
        foreach ($invoices as $invoice) {
            if ($invoice->getCreatedAt() === null) {
                continue;
            }
            $currency = $invoice->getDevise() ?? 'EUR';
            $totals[$currency] ??= $months;
            $key = $invoice->getCreatedAt()->format('Y-m');
            if (isset($totals[$currency][$key])) {
                $totals[$currency][$key] += (float) $invoice->getAmount();
            }
        }
        $spent = [];
        $expenses = $this->em->createQuery('SELECT e FROM ' . Expense::class . ' e WHERE e.date >= :start')->setParameter('start', $start)->getResult();
        foreach ($expenses as $expense) {
            $key = $expense->getDate()?->format('Y-m');
            if ($key !== null && isset($months[$key])) {
                $spent[$expense->getCurrency()] ??= $months;
                $spent[$expense->getCurrency()][$key] += (float) $expense->getAmount();
            }
        }
        $chart = ChartData::labels(array_keys($months));
        foreach ($totals as $currency => $values) {
            $chart->series((string) $currency, array_values($values));
        }
        foreach ($spent as $currency => $values) {
            $chart->series($this->translator->trans('admin.resource.expense') . ' ' . $currency, array_values($values));
        }

        return $chart;
    }

    /** The currency most invoices use (the main one without invoices). */
    private function mainCurrency(): string
    {
        $row = $this->em->createQuery('SELECT i.devise AS currency, COUNT(i.id) AS n FROM ' . Invoice::class . ' i WHERE i.devise IS NOT NULL GROUP BY i.devise ORDER BY n DESC')
            ->setMaxResults(1)->getOneOrNullResult();

        return \is_array($row) && \is_string($row['currency']) && $row['currency'] !== '' ? $row['currency'] : $this->currency->get();
    }

    /** Payments received (with tax) between two dates, on invoices in that currency. */
    private function received(DateTimeImmutable $from, DateTimeImmutable $to, string $currency): float
    {
        return (float) $this->em->createQuery('SELECT SUM(p.amount) FROM ' . Payment::class . ' p JOIN p.invoice i WHERE p.date >= :from AND p.date < :to AND i.devise = :currency')
            ->setParameters(['from' => $from, 'to' => $to, 'currency' => $currency])->getSingleScalarResult();
    }

    /** Expenses (excl. tax) dated between two dates, in that currency. */
    private function spent(DateTimeImmutable $from, DateTimeImmutable $to, string $currency): float
    {
        return (float) $this->em->createQuery('SELECT SUM(e.amount) FROM ' . Expense::class . ' e WHERE e.date >= :from AND e.date < :to AND e.currency = :currency')
            ->setParameters(['from' => $from, 'to' => $to, 'currency' => $currency])->getSingleScalarResult();
    }
}
