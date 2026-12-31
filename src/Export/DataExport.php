<?php

declare(strict_types=1);

namespace App\Export;

use App\Api\ContentNormalizer;
use App\Api\ContentResources;
use App\Backup\DatabaseBackup;
use App\Storage\Storages;
use Doctrine\DBAL\Exception\InvalidFieldNameException;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;

/**
 * Everything the install holds, in one zip the owner can take anywhere (no lock-in): a consistent copy of the
 * database, every data API resource as JSON (the API format) and CSV (one column per field, translations as
 * field.fr / field.en / field.ar), and the uploaded files (local disk or cloud storage). Used by Paramètres →
 * Sauvegardes and app:export.
 */
final readonly class DataExport
{
    private const int PAGE = 500;

    /** Uploads above this total are left out (listed in the README instead), so the zip stays downloadable. */
    private const int MAX_UPLOADS_BYTES = 500 * 1024 * 1024;

    public function __construct(
        private ContentResources $resources,
        private ContentNormalizer $normalizer,
        private EntityManagerInterface $entityManager,
        private DatabaseBackup $backups,
        private Storages $storages,
    ) {
    }

    /**
     * Writes the zip and returns its path and what it holds.
     *
     * @return array{file: string, resources: array<string, int>, uploads: int, uploadsSkipped: bool}
     */
    public function create(string $file): array
    {
        $zip = new \ZipArchive();
        if ($zip->open($file, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException(\sprintf('Cannot write "%s".', $file));
        }
        $temp = [];
        $database = $this->backups->databasePath() !== null ? $this->backups->createLocal(sys_get_temp_dir() . '/suite-export-' . bin2hex(random_bytes(4)), 1)['file'] : null;
        if ($database !== null) {
            $zip->addFile($database, 'database.sqlite');
            $temp[] = $database;
        }

        $counts = [];
        foreach ($this->resources->all() as $name => $definition) {
            [$json, $csv, $counts[$name]] = $this->resource($definition);
            $zip->addFile($json, "data/$name.json");
            $zip->addFile($csv, "data/$name.csv");
            array_push($temp, $json, $csv);
        }

        [$uploads, $skipped] = $this->uploads($zip);
        $zip->addFromString('README.txt', $this->readme($counts, $uploads, $skipped, $database !== null));
        $zip->close();
        foreach ($temp as $path) {
            @unlink($path);
        }
        if ($database !== null) {
            @rmdir(\dirname($database));
        }

        return ['file' => $file, 'resources' => $counts, 'uploads' => $uploads, 'uploadsSkipped' => $skipped];
    }

    /**
     * @param array{class: class-string, fields: array<string, array<string, mixed>>} $definition
     *
     * @return array{0: string, 1: string, 2: int} JSON file, CSV file, number of records
     */
    private function resource(array $definition): array
    {
        $json = (string) tempnam(sys_get_temp_dir(), 'exp');
        $csv = (string) tempnam(sys_get_temp_dir(), 'exp');
        $jsonOut = fopen($json, 'w');
        $csvOut = fopen($csv, 'w');
        if ($jsonOut === false || $csvOut === false) {
            throw new \RuntimeException('Cannot write temporary export files.');
        }
        $columns = ['id'];
        foreach ($definition['fields'] as $field => $spec) {
            if ($spec['translatable'] ?? false) {
                array_push($columns, ...array_map(static fn (string $locale): string => "$field.$locale", $this->normalizer->locales));
            } else {
                $columns[] = $field;
            }
        }
        fwrite($csvOut, "\u{FEFF}");
        fputcsv($csvOut, $columns, escape: '');
        fwrite($jsonOut, '[');

        $count = 0;
        for ($offset = 0; ($records = $this->page($definition['class'], $offset)) !== []; $offset += self::PAGE) {
            foreach ($records as $record) {
                $data = $this->normalizer->normalize($definition, $record);
                fwrite($jsonOut, ($count++ > 0 ? ',' : '') . "\n" . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                fputcsv($csvOut, array_map(static fn (string $column): string => self::cell($data, $column), $columns), escape: '');
            }
            $this->entityManager->clear();
        }
        fwrite($jsonOut, "\n]\n");
        fclose($jsonOut);
        fclose($csvOut);

        return [$json, $csv, $count];
    }

    /**
     * @param class-string $class
     *
     * @return list<object>
     */
    private function page(string $class, int $offset): array
    {
        try {
            return $this->entityManager->getRepository($class)->findBy([], ['id' => 'ASC'], self::PAGE, $offset);
        } catch (TableNotFoundException | InvalidFieldNameException) {
            return []; // its migration has not run yet
        }
    }

    /** @param array<string, mixed> $data */
    private static function cell(array $data, string $column): string
    {
        $parts = explode('.', $column, 2);
        $field = $parts[0];
        $locale = $parts[1] ?? null;
        $value = $data[$field] ?? null;
        if ($locale !== null) {
            $value = \is_array($value) ? ($value[$locale] ?? null) : null;
        }

        return match (true) {
            $value === null => '',
            \is_bool($value) => $value ? '1' : '0',
            \is_array($value) => (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            \is_scalar($value) => (string) $value,
            default => '',
        };
    }

    /** @return array{0: int, 1: bool} files added, whether they were left out for size */
    private function uploads(\ZipArchive $zip): array
    {
        $files = [];
        $total = 0;
        // Images are in public/assets/; the rest of public/ is the application's own.
        foreach (['media' => [$this->storages->media(), 'assets'], 'files' => [$this->storages->files(), '']] as $folder => [$storage, $root]) {
            try {
                foreach ($storage->listContents($root, true) as $item) {
                    if ($item->isFile()) {
                        $total += $storage->fileSize($item->path());
                        $files[] = [$folder, $storage, $item->path()];
                    }
                }
            } catch (FilesystemException) {
                // storage not reachable: the export still holds the data
            }
        }
        if ($total > self::MAX_UPLOADS_BYTES) {
            return [\count($files), true];
        }
        foreach ($files as [$folder, $storage, $path]) {
            /** @var FilesystemOperator $storage */
            try {
                $zip->addFromString("uploads/$folder/$path", $storage->read($path));
            } catch (FilesystemException) {
                continue;
            }
        }

        return [\count($files), false];
    }

    /** @param array<string, int> $counts */
    private function readme(array $counts, int $uploads, bool $skipped, bool $database): string
    {
        $lines = [
            'Ajroud Suite: full export, ' . date('Y-m-d H:i'),
            '',
            $database ? 'database.sqlite  a consistent copy of the database (SQLite 3): open it with any SQLite tool, or put everything back with php bin/console app:restore <this zip>.' : 'No database file: the install does not use SQLite.',
            'data/<resource>.json  every record as the data API returns it (docs/08-content-api.md).',
            'data/<resource>.csv   the same, one column per field (translations as field.fr, field.en, field.ar), UTF-8.',
            $skipped
                ? \sprintf('uploads/  left out: %d files above %d MB. Copy them from the storage directly.', $uploads, self::MAX_UPLOADS_BYTES / 1024 / 1024)
                : \sprintf('uploads/  the %d uploaded files (media: images; files: documents).', $uploads),
            '',
            'Records per resource:',
        ];
        foreach ($counts as $name => $count) {
            $lines[] = \sprintf('  %-16s %d', $name, $count);
        }

        return implode("\n", $lines) . "\n";
    }
}
