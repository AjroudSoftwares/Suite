<?php

declare(strict_types=1);

namespace App\Event;

/**
 * Dispatched once the demo data is loaded (suite:demo:load), with some of the records by data API resource name, so
 * modules add their part (mcp: changes awaiting review from "Claude").
 */
final class DemoDataEvent
{
    /** @param array<string, list<object>> $records */
    public function __construct(public readonly array $records)
    {
    }
}
