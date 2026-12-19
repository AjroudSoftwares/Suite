<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Import;

/**
 * Where imports are recorded, to list them on the import page and undo them. The bundle keeps them in the session
 * (SessionExchangeStore); an app aliases this interface to its own storage (a Doctrine table) to keep them for good.
 */
interface ImportHistory
{
    /** Adds a run, or replaces the run with the same id (marked as undone). */
    public function record(ImportRun $run): void;

    /** @return list<ImportRun> the latest runs of an admin, newest first */
    public function latest(string $admin, int $limit = 10): array;

    public function get(string $id): ?ImportRun;
}
