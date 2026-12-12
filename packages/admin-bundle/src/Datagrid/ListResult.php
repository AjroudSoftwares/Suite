<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Datagrid;

/**
 * One page of a list, with the state that produced it (search, filters, sort). Templates receive it as `list`.
 */
final readonly class ListResult
{
    /**
     * @param list<object>         $items
     * @param array<string, mixed> $filters active filters, by field name
     */
    public function __construct(
        public array $items,
        public int $total,
        public int $page,
        public int $perPage,
        public ?string $sort,
        public string $direction,
        public string $search,
        public array $filters,
    ) {
    }

    public function pages(): int
    {
        return max(1, (int) ceil($this->total / $this->perPage));
    }

    public function first(): int
    {
        return $this->total === 0 ? 0 : ($this->page - 1) * $this->perPage + 1;
    }

    public function last(): int
    {
        return min($this->total, $this->page * $this->perPage);
    }

    /**
     * Query parameters reproducing this list, with some changed (null removes one). Used for sort, page and filter links.
     *
     * @param array<string, mixed> $changes
     *
     * @return array<string, mixed>
     */
    public function query(array $changes = []): array
    {
        $query = array_filter([
            'q' => $this->search !== '' ? $this->search : null,
            'sort' => $this->sort,
            'dir' => $this->sort !== null ? strtolower($this->direction) : null,
            'page' => $this->page > 1 ? $this->page : null,
            'filter' => $this->filters !== [] ? $this->filters : null,
        ], static fn (mixed $v): bool => $v !== null);

        return array_filter(array_replace($query, $changes), static fn (mixed $v): bool => $v !== null);
    }

    /**
     * Query parameters without one filter (for the "remove" link of a filter chip).
     *
     * @return array<string, mixed>
     */
    public function withoutFilter(string $name): array
    {
        $filters = $this->filters;
        unset($filters[$name]);

        return $this->query(['filter' => $filters !== [] ? $filters : null, 'page' => null]);
    }
}
