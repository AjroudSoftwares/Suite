<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Dashboard;

use AjroudSoftwares\AdminBundle\Menu\MenuItem;

/**
 * One dashboard widget, declared with DashboardBuilder. The fluent methods adjust it; its value is computed only when
 * the widget is displayed (each widget loads on its own, so a slow one never delays the page).
 */
final class Widget
{
    private int $width;
    private ?string $role = null;
    private int $cacheSeconds = 0;
    private ?string $icon = null;
    private ?string $link = null;

    /**
     * @param 'stat'|'chart'|'table'|'links' $type
     * @param array<string, mixed>           $options type-specific: value/previous/format/currency (stat), data/chart (chart), admin/limit (table), items (links)
     */
    public function __construct(
        public readonly string $name,
        public readonly string $type,
        public readonly string $title,
        public readonly array $options,
    ) {
        $this->width = match ($type) {
            'stat' => 3,
            'chart' => 8,
            default => 4,
        };
    }

    /** Columns out of 12 on large screens (stat 3, chart 8, others 4 by default). Full width on phones. */
    public function width(int $columns): self
    {
        $this->width = max(1, min(12, $columns));

        return $this;
    }

    /** Only users with this role (or security attribute) see the widget. */
    public function role(string $role): self
    {
        $this->role = $role;

        return $this;
    }

    /** Keeps the rendered widget for this many seconds, per user. */
    public function cache(int $seconds): self
    {
        $this->cacheSeconds = max(0, $seconds);

        return $this;
    }

    /** Icon shown in the widget's corner, "prefix:name". */
    public function icon(string $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    /** Makes the widget title a link to this admin's list (admin name) or URL (starting with "/"). */
    public function link(string $adminOrUrl): self
    {
        $this->link = $adminOrUrl;

        return $this;
    }

    public function getWidth(): int
    {
        return $this->width;
    }

    public function getRole(): ?string
    {
        return $this->role;
    }

    public function getCacheSeconds(): int
    {
        return $this->cacheSeconds;
    }

    public function getIcon(): ?string
    {
        return $this->icon;
    }

    public function getLink(): ?string
    {
        return $this->link;
    }

    /** @return list<MenuItem> links of a "links" widget */
    public function items(): array
    {
        $items = $this->options['items'] ?? [];

        return \is_array($items) ? array_values(array_filter($items, static fn (mixed $i): bool => $i instanceof MenuItem)) : [];
    }
}
