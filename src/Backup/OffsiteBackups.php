<?php

declare(strict_types=1);

namespace App\Backup;

/**
 * Copies of the database off the server. Implemented by the cloud module (Enterprise, Azure Blob); Community keeps
 * local copies only (DatabaseBackup::createLocal()).
 */
interface OffsiteBackups
{
    /** Credentials are set (e.g. AZURE_STORAGE_CONNECTION_STRING). */
    public function isConfigured(): bool;

    /** The setting to fill in when not configured, shown in the admin. */
    public function settingName(): string;

    /**
     * Uploads a compressed copy of $file and deletes copies older than $keepDays (never the one just sent).
     *
     * @return array{name: string, size: int, deleted: int}
     */
    public function upload(string $file, int $keepDays): array;

    /** @return list<array{name: string, date: ?\DateTimeInterface, size: int}> newest first */
    public function list(): array;

    /** Whether the storage answers (for /health). */
    public function isHealthy(): bool;
}
