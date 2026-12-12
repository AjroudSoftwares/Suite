<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Dashboard;

/**
 * What a chart widget's callback returns: labels and one or more series. Colors come from the admin theme.
 *
 *     ChartData::labels(['Jan', 'Feb'])->series('Invoiced', [1200, 900])->series('Paid', [1000, 900]);
 */
final class ChartData
{
    /** @var list<array{label: string, data: list<int|float>}> */
    private array $series = [];

    /** @param list<string> $labels */
    private function __construct(public readonly array $labels)
    {
    }

    /** @param list<string> $labels one per point (x axis, or slices of a doughnut) */
    public static function labels(array $labels): self
    {
        return new self($labels);
    }

    /** @param list<int|float> $data one value per label */
    public function series(string $label, array $data): self
    {
        $this->series[] = ['label' => $label, 'data' => $data];

        return $this;
    }

    /** @return array{labels: list<string>, series: list<array{label: string, data: list<int|float>}>} */
    public function toArray(): array
    {
        return ['labels' => $this->labels, 'series' => $this->series];
    }
}
