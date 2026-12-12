---
title: Build the dashboard
summary: Fill the admin home page with stat cards (with trend), Chart.js charts, latest-record tables and links, each loading on its own.
applies_to: 0.1
related: [reference/php-api.md, how-to/override-templates.md, how-to/add-menu-items.md]
---

# Build the dashboard

**Result:** the home page shows your key figures, charts and latest records. The page appears at once; each widget loads in parallel, so a slow query never delays the others.

## Steps

Write one service implementing `DashboardInterface`. With autoconfiguration (the default), nothing else is needed.

<!-- example: src/Dashboard/AppDashboard.php -->
```php
<?php

declare(strict_types=1);

namespace App\Dashboard;

use AjroudSoftwares\AdminBundle\Dashboard\ChartData;
use AjroudSoftwares\AdminBundle\Dashboard\DashboardBuilder;
use AjroudSoftwares\AdminBundle\Dashboard\DashboardInterface;
use App\Entity\Article;
use App\Entity\ArticleStatus;
use Doctrine\ORM\EntityManagerInterface;

// The only dashboard of the app: autoconfiguration registers it. Widgets are computed when shown, one by one.
final readonly class AppDashboard implements DashboardInterface
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function build(DashboardBuilder $dashboard): void
    {
        $dashboard->stat('published', 'Published articles', fn (): int => $this->count('a.status = :s', ['s' => ArticleStatus::Published]))
            ->icon('bi:newspaper')
            ->link('article');
        $dashboard->stat('drafts', 'Drafts', fn (): int => $this->count('a.status = :s', ['s' => ArticleStatus::Draft]))
            ->link('article');
        // With the previous period: the card shows the change.
        $dashboard->stat(
            'this_month',
            'Published this month',
            fn (): int => $this->publishedBetween(new \DateTimeImmutable('first day of this month midnight'), new \DateTimeImmutable()),
            previous: fn (): int => $this->publishedBetween(new \DateTimeImmutable('first day of last month midnight'), new \DateTimeImmutable('first day of this month midnight')),
        )->cache(300);
        $dashboard->chart('per_category', 'Articles per category', $this->perCategory(...), chart: 'doughnut')->width(4);
        $dashboard->chart('per_day', 'Published per day', $this->perDay(...))->width(8);
        $dashboard->table('latest', 'Latest articles', admin: 'article', limit: 5);
    }

    /** @param array<string, mixed> $parameters */
    private function count(string $where, array $parameters = []): int
    {
        return (int) $this->em->createQuery('SELECT COUNT(a.id) FROM ' . Article::class . ' a WHERE ' . $where)
            ->setParameters($parameters)
            ->getSingleScalarResult();
    }

    private function publishedBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): int
    {
        return $this->count('a.publishedAt >= :from AND a.publishedAt < :to', ['from' => $from, 'to' => $to]);
    }

    private function perCategory(): ChartData
    {
        $rows = $this->em->createQuery('SELECT c.name AS name, COUNT(a.id) AS total FROM ' . Article::class . ' a JOIN a.category c GROUP BY c.name ORDER BY c.name')
            ->getArrayResult();

        return ChartData::labels(array_column($rows, 'name'))->series('Articles', array_map('intval', array_column($rows, 'total')));
    }

    private function perDay(): ChartData
    {
        $days = [];
        foreach ($this->em->getRepository(Article::class)->findAll() as $article) {
            $day = $article->getPublishedAt()?->format('Y-m-d');
            if ($day !== null) {
                $days[$day] = ($days[$day] ?? 0) + 1;
            }
        }
        ksort($days);

        return ChartData::labels(array_keys($days))->series('Articles', array_values($days));
    }
}
```

## Widgets

| `DashboardBuilder::…` | Shows | Default width |
|---|---|---|
| `stat($name, $title, fn () => $value, previous: fn () => $value, format: 'number'\|'money', currency: 'EUR')` | A figure; with `previous`, the change in % against the previous period | 3 |
| `chart($name, $title, fn (): ChartData => …, chart: 'bar'\|'line'\|'doughnut')` | A Chart.js chart, colored from the theme (light and dark), plus a hidden table for screen readers | 8 |
| `table($name, $title, admin: 'article', limit: 5)` | The latest records of an admin, in its default order and scope, linked to their detail page | 4 |
| `links($name, $title, [MenuItem …])` | Shortcuts | 4 |

`ChartData::labels([...])->series('Label', [values…])`: one value per label; add several series for grouped bars or several lines.

| On any widget | Effect |
|---|---|
| `->width(1…12)` | Columns on large screens (half width on tablets, full width on phones) |
| `->icon('bi:inbox')` | Icon in the corner |
| `->link('article')` or `->link('/admin/report')` | Title linked to an admin's list or a URL |
| `->role('ROLE_FINANCE')` | Only for users with that role |
| `->cache(300)` | Keeps the rendered widget 300 seconds (per user and language) |

## Rules

- Callbacks run only when their widget is displayed, one request per widget (route `ajroud_admin_widget`, `/widget/<name>`).
- A table widget is hidden from users who cannot open its admin's list.
- Titles are plain text or translation keys (domain `messages`).
- Chart.js (about 70 KB compressed) loads only on pages that show a chart.

## Common mistakes

- **Empty dashboard:** the class does not implement `DashboardInterface`, or is not a service.
- **"Widget names are unique…":** two widgets share a name, or it contains characters other than `a-z 0-9 _ -`.
- **A figure looks stale:** it is cached; lower or remove `->cache()`.
