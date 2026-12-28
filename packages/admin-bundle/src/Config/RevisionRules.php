<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Config;

/**
 * What $config->revisions() asked for.
 *
 * @internal
 */
final readonly class RevisionRules
{
    /** @param list<string> $except fields that are never stored in the history */
    public function __construct(public int $keep, public array $except)
    {
        if ($keep < 1) {
            throw new \InvalidArgumentException('$config->revisions(keep: …) must be at least 1.');
        }
    }
}
