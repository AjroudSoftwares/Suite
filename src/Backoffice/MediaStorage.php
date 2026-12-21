<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Upload\FileStorage;
use App\Service\UploadService;
use App\Storage\Storages;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Image fields of the admin store files under assets/media/<folder>/ through UploadService (local disk or the Blob
 * container `media`, see Storages), so existing paths and the resized WebP copies (image_webp()) keep working.
 * Receipts are business documents, not site images: they go to the private files, and only administrators open them
 * (ReceiptController). Aliased in config/services.yaml.
 */
final readonly class MediaStorage implements FileStorage
{
    /** Folder of the private files. */
    public const string RECEIPTS = 'receipts';
    private const string EXPENSES = 'expenses';

    public function __construct(
        private UploadService $uploads,
        private Storages $storages,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function store(UploadedFile $file, string $folder): string
    {
        return $folder === self::EXPENSES ? $this->uploads->storePrivate($file, self::RECEIPTS) : $this->uploads->uploadImage($file, $folder);
    }

    public function delete(string $value): void
    {
        str_starts_with($value, self::RECEIPTS . '/') ? $this->uploads->deletePrivate($value) : $this->uploads->deleteImage($value);
    }

    public function url(string $value): string
    {
        return str_starts_with($value, self::RECEIPTS . '/')
            ? $this->urls->generate('admin_receipt', ['name' => pathinfo($value, PATHINFO_FILENAME), 'extension' => pathinfo($value, PATHINFO_EXTENSION)])
            : $this->storages->mediaUrl($value);
    }
}
