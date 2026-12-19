<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Import;

/**
 * Runs large imports away from the request. When a service implements it, the import page accepts files up to
 * maxRows() lines, hands every import above BACKGROUND_FROM lines to start() once the check is done, and lists
 * progress() under the upload form, reloading itself while one runs. Without one, imports run in the request (up to
 * CsvImporter's 2,000 lines). An implementation stores the job, runs ImportRunner::chunks() through
 * ImportRunner::run() (after the response, or in a worker) and records an ImportRun in the ImportHistory at the end,
 * so the import can be undone like the others.
 */
interface BackgroundImports
{
    /** Imports of more lines than this run in the background. */
    public const int BACKGROUND_FROM = 300;

    /** The most lines a file may have. */
    public function maxRows(): int;

    /** Queues the import; it must not run inside this call. */
    public function start(ImportJob $job): void;

    /** @return list<ImportProgress> the latest background imports of an admin, newest first */
    public function progress(string $admin): array;
}
