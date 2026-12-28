<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Config;

/**
 * What $config->siteSearch() asked for.
 *
 * @internal
 */
final readonly class SearchRules
{
    /**
     * @param non-empty-list<string>                $fields
     * @param (\Closure(object, string): bool)|null $visible
     */
    public function __construct(public array $fields, public ?\Closure $visible)
    {
    }
}
