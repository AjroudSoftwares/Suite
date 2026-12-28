<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp;

/**
 * What the permission table of the "AI apps" page lists: every admin by default. Alias it to your own service when
 * your tools work on something else.
 */
interface PermissionSubjects
{
    /** @return array<string, array{label: string, levels: list<AccessLevel>}> by name; levels: those that make sense, None included */
    public function subjects(): array;
}
