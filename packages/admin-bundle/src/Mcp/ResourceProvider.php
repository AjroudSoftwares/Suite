<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp;

/** Implement it in a service to let connected AI apps read texts of yours: a style guide, a glossary (found by autoconfiguration). */
interface ResourceProvider
{
    /** @return iterable<Resource> */
    public function resources(): iterable;
}
