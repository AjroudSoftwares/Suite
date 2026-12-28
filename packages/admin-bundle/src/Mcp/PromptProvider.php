<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp;

/** Implement it in a service to offer ready-made prompts to connected AI apps (found by autoconfiguration). */
interface PromptProvider
{
    /** @return iterable<Prompt> */
    public function prompts(): iterable;
}
