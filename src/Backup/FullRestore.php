<?php

declare(strict_types=1);

namespace App\Backup;

use App\Storage\Storages;
use Doctrine\DBAL\Connection;
use Doctrine\Migrations\DependencyFactory;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Puts a full export (App\Export\DataExport) back: the database and the uploaded files. To move an install to another
 * server, or from Community to Enterprise. Everything is checked before anything changes, an install that already holds
 * records is refused unless asked, and its database is backed up first. Used by app:restore.
 */
final readonly class FullRestore
{
    /** An install is "empty" when these have no record. */
    private const array BUSINESS = ['prospect', 'quote', 'contact', 'supplier', 'expense', 'product', 'deal'];

    /** What an upload may be: nothing a web server could run. */
    private const array EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg', 'ico', 'pdf', 'txt', 'md', 'csv', 'xls', 'xlsx', 'ods', 'doc', 'docx', 'odt', 'ppt', 'pptx', 'odp', 'zip', 'xml', 'json', 'mp3', 'mp4', 'webm', 'mov', 'eml', 'ics', 'vcf'];

    public function __construct(
        private Connection $connection,
        private DatabaseBackup $backups,
        private Storages $storages,
        #[Autowire(service: 'doctrine.migrations.dependency_factory')]
        private ?DependencyFactory $migrations = null,
    ) {
    }

    /**
     * What a file holds and why it cannot be restored, if so. Changes nothing.
     *
     * @return array{problems: list<string>, notes: list<string>, records: array<string, int>, uploads: int}
     */
    public function check(string $file): array
    {
        $result = ['problems' => [], 'notes' => [], 'records' => [], 'uploads' => 0];
        if ($this->backups->databasePath() === null) {
            $result['problems'][] = 'This install does not use an SQLite file.';

            return $result;
        }
        $zip = new \ZipArchive();
        if ($zip->open($file, \ZipArchive::RDONLY) !== true) {
            $result['problems'][] = 'Not a zip file, or it is damaged.';

            return $result;
        }
        $result['uploads'] = \count(iterator_to_array($this->uploads($zip), false));
        $copy = $this->extractDatabase($zip);
        $zip->close();
        if ($copy === null) {
            $result['problems'][] = 'No database.sqlite in it: not a full export.';

            return $result;
        }
        try {
            $this->checkDatabase($copy, $result);
        } catch (\PDOException) {
            $result['problems'][] = 'Its database cannot be read.';
        } finally {
            unlink($copy);
        }

        return $result;
    }

    /** Whether this install holds no business record yet. */
    public function isEmpty(): bool
    {
        return array_all(self::BUSINESS, fn (string $table): bool => (int) $this->connection->fetchOne("SELECT COUNT(*) FROM $table") === 0);
    }

    /**
     * Restores a file that check() accepts.
     *
     * @return array{backup: string, uploads: int, skipped: list<string>} the previous database, files written and refused
     */
    public function restore(string $file, bool $replace = false): array
    {
        $problems = $this->check($file)['problems'];
        if ($problems !== []) {
            throw new \InvalidArgumentException(implode(' ', $problems));
        }
        if (!$replace && !$this->isEmpty()) {
            throw new \LogicException('This install already holds records.');
        }
        $path = $this->backups->databasePath() ?? throw new \LogicException('No SQLite file.');
        $backup = $this->backups->createLocal()['file'];
        $zip = new \ZipArchive();
        $zip->open($file, \ZipArchive::RDONLY);
        $copy = $this->extractDatabase($zip, \dirname($path)) ?? throw new \LogicException('No database.');
        $this->connection->close();
        foreach (['-wal', '-shm', '-journal'] as $suffix) { // of the database being replaced
            if (is_file($path . $suffix)) {
                unlink($path . $suffix);
            }
        }
        chmod($copy, fileperms($path) & 0777);
        if (!rename($copy, $path)) {
            unlink($copy);

            throw new \RuntimeException('The database file could not be replaced; nothing changed.');
        }

        $written = 0;
        $skipped = [];
        foreach ($this->uploads($zip) as $entry => [$folder, $key]) {
            if (!self::isSafe($folder, $key)) {
                $skipped[] = $entry;
                continue;
            }
            $stream = $zip->getStream($entry);
            if ($stream === false) {
                $skipped[] = $entry;
                continue;
            }
            ($folder === 'media' ? $this->storages->media() : $this->storages->files())->writeStream($key, $stream);
            ++$written;
        }
        $zip->close();

        return ['backup' => $backup, 'uploads' => $written, 'skipped' => $skipped];
    }

    /** @param array{problems: list<string>, notes: list<string>, records: array<string, int>, uploads: int} $result */
    private function checkDatabase(string $path, array &$result): void
    {
        $database = new \PDO('sqlite:' . $path, options: [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        if ($this->column($database, 'PRAGMA integrity_check') !== ['ok']) {
            $result['problems'][] = 'Its database is damaged.';

            return;
        }
        $tables = $this->column($database, "SELECT name FROM sqlite_master WHERE type = 'table'");
        if (array_diff(['user', 'prospect', 'quote'], $tables) !== []) {
            $result['problems'][] = 'Its database is not one of this application.';

            return;
        }
        foreach (array_intersect(self::BUSINESS, $tables) as $table) {
            $result['records'][$table] = (int) $this->column($database, "SELECT COUNT(*) FROM $table")[0];
        }
        if ($this->migrations === null || !\in_array('doctrine_migration_versions', $tables, true)) {
            return;
        }
        $known = array_map(static fn (object $migration): string => (string) $migration->getVersion(), $this->migrations->getMigrationRepository()->getMigrations()->getItems());
        $modules = [];
        foreach (array_diff($this->column($database, 'SELECT version FROM doctrine_migration_versions'), $known) as $version) {
            $namespace = strstr($version, '\\Version', true) ?: $version;
            if ($namespace === 'DoctrineMigrations') {
                $result['problems'][] = 'It comes from a newer version of the application: update this install first.';

                return;
            }
            $modules[$namespace] = true;
        }
        foreach (array_keys($modules) as $namespace) {
            $result['notes'][] = \sprintf('It has data of a module that is not installed here (%s): kept in the database, not shown.', $namespace);
        }
    }

    /** @return list<string> */
    private function column(\PDO $database, string $sql): array
    {
        $statement = $database->query($sql);

        return $statement === false ? [] : array_values(array_map(static fn (mixed $value): string => \is_scalar($value) ? (string) $value : '', $statement->fetchAll(\PDO::FETCH_COLUMN)));
    }

    private function extractDatabase(\ZipArchive $zip, ?string $folder = null): ?string
    {
        $stream = $zip->getStream('database.sqlite');
        if ($stream === false) {
            return null;
        }
        $target = ($folder ?? sys_get_temp_dir()) . '/restore-' . bin2hex(random_bytes(6)) . '.sqlite';
        if (file_put_contents($target, $stream) === false) {
            throw new \RuntimeException(\sprintf('Cannot write in "%s".', \dirname($target)));
        }

        return $target;
    }

    /** @return iterable<string, array{string, string}> entry => [media or files, key] */
    private function uploads(\ZipArchive $zip): iterable
    {
        for ($index = 0; $index < $zip->numFiles; ++$index) {
            $entry = (string) $zip->getNameIndex($index);
            if (preg_match('#^uploads/(media|files)/(.+[^/])$#', $entry, $match) === 1) {
                yield $entry => [$match[1], $match[2]];
            }
        }
    }

    /** Images stay in public/assets/, and nothing can be put elsewhere or be run by the web server. */
    private static function isSafe(string $folder, string $key): bool
    {
        return !str_contains($key, '\\') && !str_contains($key, "\0") && !str_contains($key, ':')
            && array_all(explode('/', $key), static fn (string $part): bool => $part !== '' && $part[0] !== '.')
            && ($folder === 'files' || str_starts_with($key, 'assets/'))
            && \in_array(strtolower(pathinfo($key, \PATHINFO_EXTENSION)), self::EXTENSIONS, true);
    }
}
