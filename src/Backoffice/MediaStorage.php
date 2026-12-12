<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Upload\FileStorage;
use App\Service\UploadService;
use App\Storage\Storages;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Image fields of the admin store files under assets/media/<folder>/ through UploadService (local disk or the Blob
 * container `media`, see Storages), so existing paths and the resized WebP copies (image_webp()) keep working.
 * Aliased in config/services.yaml.
 */
final readonly class MediaStorage implements FileStorage
{
    public function __construct(
        private UploadService $uploads,
        private Storages $storages,
    ) {
    }

    public function store(UploadedFile $file, string $folder): string
    {
        return $this->uploads->uploadImage($file, $folder);
    }

    public function delete(string $value): void
    {
        $this->uploads->deleteImage($value);
    }

    public function url(string $value): string
    {
        return $this->storages->mediaUrl($value);
    }
}
