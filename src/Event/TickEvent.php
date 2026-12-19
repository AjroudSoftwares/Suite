<?php

declare(strict_types=1);

namespace App\Event;

/**
 * The app's clock: `app:tick` dispatches it every hour (App Service WebJob "tick", or the Docker entrypoint's loop).
 * Modules listen to run their scheduled work (exports, reminders…) and report what they did; a listener that fails
 * must catch its own errors so the others still run. Work that is due "at 8:00" runs on the first tick from 8:00.
 */
final class TickEvent
{
    /** @var list<string> */
    private array $reports = [];

    public function __construct(public readonly \DateTimeImmutable $now)
    {
    }

    /** One line for the command's output (the WebJob log). */
    public function report(string $line): void
    {
        $this->reports[] = $line;
    }

    /** @return list<string> */
    public function reports(): array
    {
        return $this->reports;
    }
}
