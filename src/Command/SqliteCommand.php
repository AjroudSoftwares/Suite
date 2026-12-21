<?php

declare(strict_types=1);

namespace App\Command;

use App\Backup\BrokenLinks;
use App\Backup\DatabaseBackup;
use Doctrine\DBAL\Connection;
use PDO;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Health report and maintenance for the production SQLite database on Azure App Service.
 *
 * Always run it as the PHP-FPM user, never as root (root-owned journal/side files lock the app out):
 *   su -s /bin/sh www-data -c "php /home/site/wwwroot/bin/console app:sqlite"
 *
 * See docs/02-deployment.md ("SQLite on App Service").
 */
#[AsCommand(name: 'app:sqlite', description: 'SQLite health report, journal mode switch and rotated backups')]
final class SqliteCommand extends Command
{
    public function __construct(private readonly Connection $connection, private readonly DatabaseBackup $backups, private readonly BrokenLinks $links)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('journal-mode', null, InputOption::VALUE_REQUIRED, 'Switch the journal mode (delete = recommended on Azure network storage, wal)')
            ->addOption('backup', null, InputOption::VALUE_OPTIONAL, 'Write a consistent backup (VACUUM INTO) to this directory', false)
            ->addOption('keep', null, InputOption::VALUE_REQUIRED, 'With --backup: delete backups older than this many days', '14')
            ->addOption('offsite', null, InputOption::VALUE_NONE, 'With --backup: also upload a gzipped copy to the Blob container "backups"')
            ->addOption('offsite-keep', null, InputOption::VALUE_REQUIRED, 'With --offsite: delete off-site copies older than this many days', '30')
            ->addOption('full-check', null, InputOption::VALUE_NONE, 'Run PRAGMA integrity_check instead of the faster quick_check')
            ->addOption('repair-links', null, InputOption::VALUE_NONE, 'Back up, then empty the links to records that no longer exist (or delete the record when its rule says so)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $pdo = $this->connection->getNativeConnection();
        if (!$pdo instanceof PDO || $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
            $io->error('The default connection is not SQLite.');

            return self::FAILURE;
        }
        $path = (string) ($this->connection->getParams()['path'] ?? '');
        if ($path === '' || !is_file($path)) {
            $io->error(sprintf('SQLite file not found (path: "%s").', $path));

            return self::FAILURE;
        }

        $status = self::SUCCESS;

        if (null !== $mode = $input->getOption('journal-mode')) {
            $mode = strtolower((string) $mode);
            if (!in_array($mode, ['delete', 'wal'], true)) {
                $io->error('--journal-mode must be "delete" or "wal".');

                return self::INVALID;
            }
            // Needs exclusive access: fails with "database is locked" while other connections are open
            // (stop the email WebJob first; web requests are short and are waited for).
            $newMode = strtolower(self::pragma($pdo, 'PRAGMA journal_mode = ' . $mode));
            if ($newMode !== $mode) {
                $io->error(sprintf('Journal mode is still "%s" (another connection is probably open: stop the WebJob and retry).', $newMode));
                $status = self::FAILURE;
            } else {
                $io->success(sprintf('Journal mode switched to "%s".', $newMode));
            }
        }

        if (false !== $backupDir = $input->getOption('backup')) {
            $status = max($status, $this->backup($io, $backupDir ?: null, (int) $input->getOption('keep'), $input->getOption('offsite') ? (int) $input->getOption('offsite-keep') : null));
        }

        if ($input->getOption('repair-links') && $this->links->find() !== []) {
            $backup = $this->backup($io, null, 14, null);
            if ($backup !== self::SUCCESS) {
                return $backup; // never without a copy to go back to
            }
            $io->success(vsprintf('Links repaired: %d emptied, %d record(s) deleted, %d left for you to decide.', $this->links->repair()));
        }

        return max($status, $this->report($io, $pdo, $path, (bool) $input->getOption('full-check')));
    }

    private function report(SymfonyStyle $io, PDO $pdo, string $path, bool $fullCheck): int
    {
        $dir = dirname($path);
        $uid = function_exists('posix_geteuid') ? posix_geteuid() : null;
        $user = $uid !== null && function_exists('posix_getpwuid') ? (posix_getpwuid($uid)['name'] ?? (string) $uid) : get_current_user();

        $journal = strtolower(self::pragma($pdo, 'PRAGMA journal_mode'));
        $check = self::pragma($pdo, $fullCheck ? 'PRAGMA integrity_check' : 'PRAGMA quick_check');
        $free = @disk_free_space($dir);

        $rows = [
            ['Database file', $path],
            ['Size', self::bytes((int) filesize($path))],
            ['Running as', $user . ($uid === 0 && fileowner($path) !== 0 ? '  <error>root: do not run maintenance as root</error>' : '')],
            ['Journal mode', $journal . ($journal === 'wal' ? '  <comment>(WAL is unreliable on network storage: --journal-mode=delete)</comment>' : '')],
            [$fullCheck ? 'integrity_check' : 'quick_check', $check === 'ok' ? '<info>ok</info>' : '<error>' . $check . '</error>'],
            ['Folder writable', is_writable($dir) ? '<info>yes</info>' : '<error>NO: SQLite cannot create its journal file</error>'],
            ['Free space (share)', $free !== false ? self::bytes((int) $free) . '  (App Service plan quota is separate: check the portal)' : 'unknown'],
        ];

        // Root is a problem when the database belongs to the PHP user (Azure: www-data), not where PHP runs as root (Docker).
        $rootProblem = $uid === 0 && fileowner($path) !== 0;
        $problems = $check !== 'ok' || !is_writable($dir) || $rootProblem;
        foreach (glob($path . '*') ?: [] as $file) {
            $owner = fileowner($file);
            if ($owner === false) {
                continue; // removed meanwhile (journal file)
            }
            $ownerName = function_exists('posix_getpwuid') ? (posix_getpwuid($owner)['name'] ?? (string) $owner) : (string) $owner;
            $foreign = $uid !== null && $owner !== $uid && $owner !== 0;
            $problems = $problems || $foreign || !is_writable($file);
            $rows[] = [
                basename($file),
                sprintf('%s, owner %s, %s%s', self::bytes((int) filesize($file)), $ownerName, is_writable($file) ? 'writable' : '<error>not writable</error>', $foreign ? '  <error>owned by another user</error>' : ''),
            ];
        }

        $io->title('SQLite health');
        $io->table(['Check', 'Result'], $rows);

        // Not a failure: the site works with them, and the nightly backup must not be reported as failed.
        if ([] !== $broken = $this->links->find()) {
            $io->section('Links to records that no longer exist');
            $io->table(['Column', 'Points to', 'Records'], array_map(static fn (array $link): array => [$link['table'] . '.' . $link['column'], $link['parent'], $link['count']], $broken));
        }

        if ($problems) {
            $io->warning('Problems found. Fix ownership/permissions as the PHP user (see docs/02-deployment.md).');

            return self::FAILURE;
        }
        $io->success('Database looks healthy.');

        return self::SUCCESS;
    }

    private function backup(SymfonyStyle $io, ?string $dir, int $keepDays, ?int $offsiteKeepDays): int
    {
        try {
            $local = $this->backups->createLocal($dir, $keepDays);
        } catch (\RuntimeException $e) {
            $io->error($e->getMessage());

            return self::FAILURE;
        }
        $io->success(sprintf('Backup written: %s (%s)', $local['file'], self::bytes((int) filesize($local['file']))));
        if ($local['deleted'] > 0) {
            $io->note(sprintf('Deleted %d backup(s) older than %d days.', $local['deleted'], $keepDays));
        }
        if ($offsiteKeepDays === null) {
            return self::SUCCESS;
        }
        if (!$this->backups->isOffsiteConfigured()) {
            $io->warning($this->backups->isOffsiteAvailable()
                ? sprintf('Off-site copy skipped: %s is not set.', $this->backups->offsiteSetting())
                : 'Off-site copy skipped: it needs the cloud module (Enterprise edition).');

            return self::FAILURE;
        }
        try {
            $sent = $this->backups->uploadOffsite($local['file'], $offsiteKeepDays);
        } catch (\Throwable $e) {
            $io->error('Off-site copy failed: ' . $e->getMessage());

            return self::FAILURE;
        }
        $io->success(sprintf('Off-site copy: %s (%s)', $sent['name'], self::bytes($sent['size'])));
        if ($sent['deleted'] > 0) {
            $io->note(sprintf('Deleted %d off-site copy(ies) older than %d days.', $sent['deleted'], $offsiteKeepDays));
        }

        return self::SUCCESS;
    }

    private static function pragma(PDO $pdo, string $sql): string
    {
        $statement = $pdo->query($sql);

        return $statement === false ? '' : (string) $statement->fetchColumn();
    }

    private static function bytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        $value = (float) $bytes;
        while ($value >= 1024 && $i < count($units) - 1) {
            $value /= 1024;
            ++$i;
        }

        return sprintf('%.1f %s', $value, $units[$i]);
    }
}
