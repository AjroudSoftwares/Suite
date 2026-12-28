<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Config;

/**
 * What $config->safeEditing() asked for.
 *
 * @internal
 */
final readonly class SafeEditingRules
{
    public function __construct(public bool $autosave)
    {
    }
}
