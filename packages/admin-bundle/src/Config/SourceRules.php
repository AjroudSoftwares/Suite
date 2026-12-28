<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Config;

/**
 * What $config->sources() asked for.
 *
 * @internal
 */
final readonly class SourceRules
{
    public function __construct(public bool $required)
    {
    }
}
