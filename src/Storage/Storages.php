<?php

declare(strict_types=1);

namespace App\Storage;

use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Symfony\Component\Asset\Packages;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Where uploads live: on the local disk, or in a cloud storage when the cloud module (Enterprise) is installed and
 * switched on (CloudStorage::isEnabled(), MEDIA_STORAGE=azure).
 *
 * - media: public images, keys relative to public/ (`assets/media/projects/x.jpg`, the value stored in the database).
 * - files: the admin file manager (plain file names). Local: LOCAL_FILES_DIR (default storage/files).
 */
final class Storages
{

    /** @var array<string, Filesystem> */
    private array $filesystems = [];

    public function __construct(
        private readonly Packages $packages,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        private readonly ?CloudStorage $cloud = null,
        /** Folder of the file manager's files, relative to the project (LOCAL_FILES_DIR). */
        #[Autowire(env: 'default::LOCAL_FILES_DIR')]
        private readonly ?string $localFilesDir = null,
    ) {
    }

    public function usesCloud(): bool
    {
        return $this->cloud?->isEnabled() ?? false;
    }

    public function media(): FilesystemOperator
    {
        return $this->usesCloud() ? $this->cloud()->media() : $this->localMedia();
    }

    public function files(): FilesystemOperator
    {
        return $this->usesCloud() ? $this->cloud()->files() : $this->localFiles();
    }

    /** URL of a media key, for templates (asset() leaves absolute URLs alone). */
    public function mediaUrl(string $key): string
    {
        return $this->usesCloud() ? $this->cloud()->mediaUrl($key) : $this->packages->getUrl($key);
    }

    /** For /health: true when uploads stay on the local disk. */
    public function isCloudHealthy(): bool
    {
        return !$this->usesCloud() || $this->cloud()->isHealthy();
    }

    public function localMedia(): Filesystem
    {
        return $this->filesystems['local-media'] ??= new Filesystem(new LocalFilesystemAdapter($this->projectDir . '/public', lazyRootCreation: true));
    }

    public function localFiles(): Filesystem
    {
        return $this->filesystems['local-files'] ??= new Filesystem(new LocalFilesystemAdapter($this->projectDir . '/' . ($this->localFilesDir ?: 'storage/files'), lazyRootCreation: true));
    }

    private function cloud(): CloudStorage
    {
        return $this->cloud ?? throw new \LogicException('No cloud storage installed.');
    }
}
