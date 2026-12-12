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
