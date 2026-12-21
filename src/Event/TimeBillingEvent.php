<?php

declare(strict_types=1);

namespace App\Event;

use App\Entity\TimeEntry;

/**
 * Asked before a time entry is put on an invoice: a listener refuses it, e.g. the mcp module while an entry an AI
 * agent recorded awaits review. Dispatched by the billing-pro module.
 */
final class TimeBillingEvent
{
    private bool $refused = false;

    public function __construct(public readonly TimeEntry $entry)
    {
    }

    public function refuse(): void
    {
        $this->refused = true;
    }

    public function isRefused(): bool
    {
        return $this->refused;
    }
}
