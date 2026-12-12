<?php

declare(strict_types=1);

namespace App\Backup;

use Doctrine\DBAL\Connection;
use PDO;

/**
 * Database backups: a consistent local copy (VACUUM INTO, next to the database in backups/), then, with the cloud
 * module (Enterprise, OffsiteBackups), a compressed copy off the server. Used by app:sqlite --backup [--offsite]
 * (nightly WebJob) and Paramètres → Sauvegardes.
 */
final readonly class DatabaseBackup
{
    public function __construct(
        private Connection $connection,
        private ?OffsiteBackups $offsite = null,
    ) {
    }

    /** The SQLite file, or null for another driver or an in-memory database. */
    public function databasePath(): ?string
    {
        $pdo = $this->connection->getNativeConnection();
        $path = (string) ($this->connection->getParams()['path'] ?? '');
        if (!$pdo instanceof PDO || $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite' || $path === '' || !is_file($path)) {
            return null;
        }

        return $path;
    }

    /**
     * Writes a consistent copy and deletes local copies older than $keepDays.
     *
     * @return array{file: string, deleted: int}
     */
    public function createLocal(?string $dir = null, int $keepDays = 14): array
    {
        $path = $this->databasePath() ?? throw new \RuntimeException('No SQLite database file to back up.');
        $dir = rtrim($dir ?? \dirname($path) . '/backups', '/');
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException(\sprintf('Cannot create the backup folder "%s".', $dir));
        }
        $name = pathinfo($path, PATHINFO_FILENAME);
        $target = \sprintf('%s/%s-%s.sqlite', $dir, $name, date('Y-m-d_His'));
        $pdo = $this->connection->getNativeConnection();
        \assert($pdo instanceof PDO);
        // VACUUM INTO: transactionally consistent copy (includes pages still in a WAL file), safe while live.
        $pdo->exec('VACUUM INTO ' . $pdo->quote($target));

        $deleted = 0;
        foreach (glob($dir . '/' . $name . '-*.sqlite') ?: [] as $old) {
            if ($old !== $target && filemtime($old) < time() - $keepDays * 86400 && @unlink($old)) {
                ++$deleted;
            }
        }

        return ['file' => $target, 'deleted' => $deleted];
    }

    /** An off-site storage is installed (cloud module), configured or not. */
    public function isOffsiteAvailable(): bool
    {
        return $this->offsite !== null;
    }

    public function isOffsiteConfigured(): bool
    {
        return $this->offsite?->isConfigured() ?? false;
    }

    /** The setting that turns off-site copies on, or null without the cloud module. */
    public function offsiteSetting(): ?string
    {
        return $this->offsite?->settingName();
    }

    /**
     * Uploads a compressed copy of $file and deletes off-site copies older than $keepDays (never the one just sent).
     *
     * @return array{name: string, size: int, deleted: int}
     */
    public function uploadOffsite(string $file, int $keepDays = 30): array
    {
        return $this->offsite()->upload($file, $keepDays);
    }

    /** @return list<array{name: string, date: ?\DateTimeInterface, size: int}> newest first */
    public function offsiteBackups(): array
    {
        return $this->offsite()->list();
    }

    /** For /health: true when off-site copies are off. */
    public function isOffsiteHealthy(): bool
    {
        return !$this->isOffsiteConfigured() || $this->offsite()->isHealthy();
    }

    /** @return list<array{name: string, date: int, size: int}> newest first */
    public function localBackups(): array
    {
        $path = $this->databasePath();
        if ($path === null) {
            return [];
        }
        $list = [];
        foreach (glob(\dirname($path) . '/backups/' . pathinfo($path, PATHINFO_FILENAME) . '-*.sqlite') ?: [] as $file) {
            $list[] = ['name' => basename($file), 'date' => (int) filemtime($file), 'size' => (int) filesize($file)];
        }
        usort($list, static fn (array $a, array $b): int => $b['date'] <=> $a['date']);

        return $list;
    }

    private function offsite(): OffsiteBackups
    {
        return $this->offsite ?? throw new \LogicException('Off-site backups need the cloud module.');
    }
}
