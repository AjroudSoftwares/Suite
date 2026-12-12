<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Dashboard;

use AjroudSoftwares\AdminBundle\Menu\MenuItem;

/**
 * Collects the widgets of the dashboard, in display order. Titles are plain text or translation keys (domain
 * "messages"); values come from callbacks, run only when the widget is displayed.
 */
final class DashboardBuilder
{
    /** @var array<string, Widget> */
    private array $widgets = [];

    /**
     * A key figure. $previous (optional) gives the same figure for the previous period: the card shows the change.
     *
     * @param \Closure(): (int|float|null)      $value
     * @param (\Closure(): (int|float|null))|null $previous
     * @param 'number'|'money'                 $format
     */
    public function stat(string $name, string $title, \Closure $value, ?\Closure $previous = null, string $format = 'number', ?string $currency = null): Widget
    {
        return $this->add(new Widget($name, 'stat', $title, ['value' => $value, 'previous' => $previous, 'format' => $format, 'currency' => $currency]));
    }

    /**
     * A chart drawn with Chart.js from the ChartData the callback returns.
     *
     * @param \Closure(): ChartData      $data
     * @param 'bar'|'line'|'doughnut' $chart
     */
    public function chart(string $name, string $title, \Closure $data, string $chart = 'bar'): Widget
    {
        return $this->add(new Widget($name, 'chart', $title, ['data' => $data, 'chart' => $chart]));
    }

    /** The latest records of an admin (its default order and scope, its first list columns). */
    public function table(string $name, string $title, string $admin, int $limit = 5): Widget
    {
        return $this->add(new Widget($name, 'table', $title, ['admin' => $admin, 'limit' => max(1, min(50, $limit))]))->link($admin);
    }

    /** @param list<MenuItem> $items */
    public function links(string $name, string $title, array $items): Widget
    {
        return $this->add(new Widget($name, 'links', $title, ['items' => $items]));
    }

    /** @return array<string, Widget> */
    public function all(): array
    {
        return $this->widgets;
    }

    private function add(Widget $widget): Widget
    {
        if (!preg_match('/^[a-z0-9_-]+$/', $widget->name) || isset($this->widgets[$widget->name])) {
            throw new \InvalidArgumentException(\sprintf('Widget names are unique and use a-z, 0-9, "_" and "-" ("%s").', $widget->name));
        }

        return $this->widgets[$widget->name] = $widget;
    }
}
