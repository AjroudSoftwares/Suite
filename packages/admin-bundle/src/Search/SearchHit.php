<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Search;

/** One record found by SiteSearch. */
final readonly class SearchHit
{
    /** @param array<string, string> $extracts field => HTML: the text around the matches, escaped, with <mark> */
    public function __construct(public object $record, public array $extracts)
    {
    }
}
