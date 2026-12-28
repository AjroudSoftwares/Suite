<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp;

/** Implement it in a service to offer your own tools to connected AI apps (found by autoconfiguration). */
interface ToolProvider
{
    /** @return iterable<Tool> */
    public function tools(): iterable;
}
