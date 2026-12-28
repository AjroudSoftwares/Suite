<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp;

/** Implement it in a service to add a card to the "AI apps" page (found by autoconfiguration). */
interface AppsSection
{
    /** HTML shown between the address to connect to and the permissions; '' for nothing. */
    public function render(): string;
}
