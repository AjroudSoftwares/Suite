<?php

declare(strict_types=1);

namespace App\Service;

use App\Storage\Storages;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Two places (App\Storage\Storages, local disk or Azure Blob): private files (admin file manager) and public images
 * (keys like assets/media/projects/x.jpg, stored in the database).
 */
final readonly class UploadService
{
    private const string PUBLIC_MEDIA = 'assets/media';

    public function __construct(private Storages $storages)
    {
    }

    /** @return list<array{filename: string, size: int, extension: string, cTime: int}> newest first */
    public function listFiles(): array
    {
        $files = [];
        foreach ($this->storages->files()->listContents('') as $item) {
            if ($item instanceof FileAttributes && !str_starts_with(basename($item->path()), '.')) {
                $files[] = [
                    'filename' => $item->path(),
                    'size' => (int) $item->fileSize(),
                    'extension' => pathinfo($item->path(), PATHINFO_EXTENSION),
                    'cTime' => (int) $item->lastModified(),
                ];
            }
        }
        usort($files, static fn (array $a, array $b): int => $b['cTime'] <=> $a['cTime']);

        return $files;
    }

    /** @param UploadedFile[] $files */
    public function uploadFiles(array $files): void
    {
        foreach ($files as $file) {
            $this->put($this->storages->files(), self::normalizeFileName($file), $file);
        }
    }

    /**
     * @return resource
     *
     * @throws NotFoundHttpException
     */
    public function readFile(string $name)
    {
        $name = self::plainName($name);
        try {
            return $this->storages->files()->readStream($name);
        } catch (FilesystemException) {
            throw new NotFoundHttpException('File not found.');
        }
    }

    public function deleteFile(string $name): void
    {
        $this->storages->files()->delete(self::plainName($name));
    }

    /** Stores a file only administrators may open, under a name nobody can guess. @return string its key, for readPrivate() */
    public function storePrivate(UploadedFile $file, string $folder): string
    {
        $key = self::privateKey($folder, $file->guessExtension() ?? 'bin');
        $this->put($this->storages->files(), $key, $file);

        return $key;
    }

    public static function privateKey(string $folder, string $extension): string
    {
        return \sprintf('%s/%s.%s', $folder, bin2hex(random_bytes(16)), strtolower($extension));
    }

    /** @return resource|null null when the file is gone from the storage */
    public function readPrivate(string $key)
    {
        try {
            return $this->storages->files()->readStream($key);
        } catch (FilesystemException) {
            return null;
        }
    }

    /** @throws FilesystemException when the storage fails (a file already gone is not an error) */
    public function deletePrivate(string $key): void
    {
        $this->storages->files()->delete($key);
    }

    /** @return string key relative to public/, as stored in the database */
    public function uploadImage(UploadedFile $file, string $folder = 'projects'): string
    {
        $key = self::PUBLIC_MEDIA . '/' . $folder . '/' . self::normalizeFileName($file);
        $this->put($this->storages->media(), $key, $file);

        return $key;
    }

    /**
     * Only removes files under assets/media, whatever the database says.
     *
     * @throws FilesystemException when the storage fails (a file already gone is not an error)
     */
    public function deleteImage(string $path): void
    {
        $key = ltrim(str_replace('\\', '/', $path), '/');
        if (!str_starts_with($key, self::PUBLIC_MEDIA . '/') || str_contains($key, '..')) {
            return;
        }
        $this->storages->media()->delete($key);
    }

    public static function normalizeFileName(UploadedFile $file): string
    {
        $name = date('d-m-Y-H-i-s') . '_' . pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);

        return (new AsciiSlugger())->slug($name, '_')->lower() . '.' . ($file->guessExtension() ?? 'bin');
    }

    private function put(FilesystemOperator $storage, string $key, UploadedFile $file): void
    {
        $stream = fopen($file->getPathname(), 'r') ?: throw new \RuntimeException('Cannot read the upload.');
        try {
            $storage->writeStream($key, $stream, ['mimetype' => $file->getMimeType()]);
        } finally {
            if (\is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    /** A plain file name: no directories, no dot files, no traversal. */
    private static function plainName(string $name): string
    {
        $base = basename(str_replace('\\', '/', $name));
        if ($base === '' || $base !== $name || str_starts_with($base, '.')) {
            throw new NotFoundHttpException('Invalid file name.');
        }

        return $base;
    }
}
