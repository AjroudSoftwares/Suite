<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Search;

/** One page of results of SiteSearch, best first. */
final readonly class SearchResult
{
    /**
     * @param list<SearchHit> $hits
     * @param int             $total about how many records match
     */
    public function __construct(public array $hits, public int $total)
    {
    }
}
