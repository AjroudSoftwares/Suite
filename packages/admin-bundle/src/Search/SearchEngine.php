<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Search;

/**
 * A search engine that keeps a copy of the public texts, one index for each admin and language ("guide_ar"). The
 * bundle has MeilisearchEngine; replace the service alias to use another one (docs/how-to/search-your-site.md).
 * Every method throws SearchUnavailable when the engine does not answer or refuses.
 */
interface SearchEngine
{
    /**
     * Prepares an index before it is filled, and creates it when it does not exist.
     *
     * @param list<string> $fields searched fields, the most important first
     */
    public function configure(string $index, array $fields, string $locale): void;

    /**
     * Adds texts, or replaces the ones of the same records.
     *
     * @param non-empty-array<array-key, array<string, string>> $texts record id => field => plain text
     */
    public function put(string $index, array $texts): void;

    /** @param non-empty-list<string> $ids records; those the index does not have are ignored */
    public function remove(string $index, array $ids): void;

    /** Empties an index; one that does not exist is ignored. */
    public function clear(string $index): void;

    /** @param list<string> $fields to return */
    public function find(string $index, string $text, array $fields, string $locale, int $limit, int $offset): EngineResult;
}
