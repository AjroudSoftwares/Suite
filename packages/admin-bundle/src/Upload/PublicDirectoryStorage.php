<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Upload;

use Symfony\Component\Asset\Packages;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Stores files under public/<directory>/<folder>/ with a unique, ASCII file name. The saved value is the path
 * relative to public/ ("uploads/projects/2026-12-04-roof-3f2a.webp"), so templates can use asset(value).
 *
 * @internal
 */
final readonly class PublicDirectoryStorage implements FileStorage
{
    public function __construct(
        private string $publicDir,
        private string $directory,
        private Packages $packages,
        private Filesystem $filesystem = new Filesystem(),
    ) {
    }

    public function store(UploadedFile $file, string $folder): string
    {
        $folder = trim((string) preg_replace('#[^a-z0-9/_-]#i', '', $folder), '/');
        $base = (new AsciiSlugger())->slug(pathinfo($file->getClientOriginalName(), \PATHINFO_FILENAME))->lower()->truncate(60)->toString();
        $name = \sprintf('%s-%s-%s.%s', date('Y-m-d'), $base !== '' ? $base : 'file', bin2hex(random_bytes(3)), $file->guessExtension() ?? 'bin');
        $relative = trim($this->directory, '/') . ($folder !== '' ? '/' . $folder : '');
        $file->move($this->publicDir . '/' . $relative, $name);

        return $relative . '/' . $name;
    }

    /** Only removes files inside public/<directory>, whatever the value says. */
    public function delete(string $value): void
    {
        $root = realpath($this->publicDir . '/' . trim($this->directory, '/'));
        $file = realpath($this->publicDir . '/' . ltrim(str_replace('\\', '/', $value), '/'));
        if ($root !== false && $file !== false && is_file($file) && str_starts_with($file, $root . \DIRECTORY_SEPARATOR)) {
            $this->filesystem->remove($file);
        }
    }

    public function url(string $value): string
    {
        return $this->packages->getUrl(ltrim($value, '/'));
    }
}
