<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Config;

/**
 * What $config->preview() asked for.
 *
 * @internal
 */
final readonly class PreviewRules
{
    /** @param \Closure(object, string): array<string, mixed> $parameters */
    public function __construct(public string $route, public \Closure $parameters)
    {
    }
}
