<?php

declare(strict_types=1);

namespace App\Storage;

use League\Flysystem\FilesystemOperator;

/**
 * Uploads in a cloud storage instead of the local disk. Implemented by the cloud module (Enterprise, Azure Blob);
 * Community has no implementation and Storages keeps everything on the local disk.
 */
interface CloudStorage
{
    /** True when uploads should go to the cloud (configured and switched on, e.g. MEDIA_STORAGE=azure). */
    public function isEnabled(): bool;

    /** Public images, same keys as the local public/ folder. */
    public function media(): FilesystemOperator;

    /** Private files of the admin file manager. */
    public function files(): FilesystemOperator;

    /** Absolute URL a visitor loads a media key from. */
    public function mediaUrl(string $key): string;

    /** Whether the storage answers (for /health). */
    public function isHealthy(): bool;
}
