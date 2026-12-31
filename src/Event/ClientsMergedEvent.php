<?php

declare(strict_types=1);

namespace App\Event;

/**
 * Two records of the same client or prospect became one (App\Service\Crm\Duplicates), in the merge's transaction:
 * whatever a module keeps by id about the removed one now belongs to the kept one. Relations are already moved.
 */
final readonly class ClientsMergedEvent
{
    public function __construct(public int $keptId, public int $removedId)
    {
    }
}
