<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Upload;

use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Where image fields store their files. The entity keeps the value store() returns (typically a path).
 * Default: PublicDirectoryStorage (public/<uploads directory>/<folder>/). Alias this interface to your own service to
 * store files elsewhere (cloud storage, an existing upload service): docs/how-to/upload-images.md.
 */
interface FileStorage
{
    /** Stores an uploaded file in a folder; returns the value to save in the entity. */
    public function store(UploadedFile $file, string $folder): string;

    /** Removes a stored file (called when it is replaced or removed). Must ignore values it does not own. */
    public function delete(string $value): void;

    /** URL showing a stored file in the admin. */
    public function url(string $value): string;
}
