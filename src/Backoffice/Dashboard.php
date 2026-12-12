<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Dashboard\ChartData;
use AjroudSoftwares\AdminBundle\Dashboard\DashboardBuilder;
use AjroudSoftwares\AdminBundle\Dashboard\DashboardInterface;
use App\Entity\Invoice;
use App\Service\Crm\SalesFigures;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/** Home page of the new admin: what needs attention, and invoicing over the last six months. */
final readonly class Dashboard implements DashboardInterface
{
    public function __construct(
        private SalesFigures $figures,
        private EntityManagerInterface $em,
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
        $dashboard->chart('invoiced', 'admin.dashboard.invoiced', $this->invoicedPerMonth(...))->width(8)->cache(600);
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
        $chart = ChartData::labels(array_keys($months));
        foreach ($totals as $currency => $values) {
            $chart->series((string) $currency, array_values($values));
        }

        return $chart;
    }
}
