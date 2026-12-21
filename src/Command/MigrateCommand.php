<?php

declare(strict_types=1);

namespace App\Command;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Metadata\MigrationPlanList;
use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\Migrations\Version\Direction;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Throwable;

/**
 * Safe replacement for doctrine:migrations:migrate on production (also behind the admin's Migrations page):
 * backs the database up, then runs the pending migrations one at a time, never the ones in SKIP, and stops at the
 * first failure. Run it as the PHP-FPM user, never as root (root-owned journal files lock the site out).
 */
#[AsCommand(name: 'app:migrate', description: 'Back up the database, then run the pending migrations (except the ones that must never run here)')]
final readonly class MigrateCommand
{
    /** Migrations that must never run on this application's databases. */
    public const SKIP = [
        'DoctrineMigrations\Version20260315114753' => 'creates the whole schema from scratch: the tables already exist',
        'DoctrineMigrations\Version20260315115314' => 'switches SQLite to WAL, which is unreliable on Azure network storage',
    ];

    public function __construct(
        #[Autowire(service: 'doctrine.migrations.dependency_factory')]
        private DependencyFactory $migrations,
        private Connection $connection,
    ) {
    }

    /** @return array{run: list<array{version: string, description: string}>, skipped: list<array{version: string, description: string, reason: string}>} */
    public function pending(): array
    {
        $this->migrations->getMetadataStorage()->ensureInitialized();
        $result = ['run' => [], 'skipped' => []];
        foreach ($this->migrations->getMigrationStatusCalculator()->getNewMigrations()->getItems() as $migration) {
            $version = (string) $migration->getVersion();
            $item = ['version' => $version, 'description' => $migration->getMigration()->getDescription()];
            if (isset(self::SKIP[$version])) {
                $result['skipped'][] = $item + ['reason' => self::SKIP[$version]];
            } else {
                $result['run'][] = $item;
            }
        }

        return $result;
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Only list what would run')]
        bool $dryRun = false,
    ): int {
        $pending = $this->pending();
        foreach ($pending['skipped'] as $item) {
            $io->writeln(sprintf('Skipped %s: %s.', self::short($item['version']), $item['reason']));
        }
        if ($pending['run'] === []) {
            $io->success('Already up to date: no migration to run.');

            return Command::SUCCESS;
        }
        if ($dryRun) {
            foreach ($pending['run'] as $item) {
                $io->writeln(sprintf('Would run %s%s.', self::short($item['version']), $item['description'] ? ' (' . $item['description'] . ')' : ''));
            }

            return Command::SUCCESS;
        }

        if (!$this->backup($io)) {
            return Command::FAILURE;
        }

        // Migrations rebuild tables: with foreign keys enforced, DROP TABLE would delete the records that depend on them.
        $sqlite = $this->connection->getDatabasePlatform() instanceof SQLitePlatform;
        try {
            if ($sqlite) {
                $this->connection->executeStatement('PRAGMA foreign_keys = OFF');
            }

            return $this->run($io, $pending['run']);
        } finally {
            if ($sqlite) {
                $this->connection->executeStatement('PRAGMA foreign_keys = ON');
            }
        }
    }

    /** @param non-empty-list<array{version: string, description: string}> $pending */
    private function run(SymfonyStyle $io, array $pending): int
    {
        $configuration = (new MigratorConfiguration())->setAllOrNothing(false);
        foreach ($pending as $item) {
            try {
                $plan = $this->migrations->getMigrationPlanCalculator()->getPlanForVersions(
                    [$this->migrations->getVersionAliasResolver()->resolveVersionAlias($item['version'])],
                    Direction::UP,
                );
                $this->migrations->getMigrator()->migrate($plan, $configuration);
            } catch (Throwable $e) {
                $io->error(sprintf('%s failed: %s. Nothing after it was run.', self::short($item['version']), $e->getMessage()));

                return Command::FAILURE;
            }
            $io->writeln(sprintf('<info>Ran %s</info>%s.', self::short($item['version']), $item['description'] ? ' (' . $item['description'] . ')' : ''));
        }
        $io->success(sprintf('%d migration(s) run.', count($pending)));

        return Command::SUCCESS;
    }

    /** A consistent copy next to the database (VACUUM INTO), before changing its schema. */
    private function backup(SymfonyStyle $io): bool
    {
        $path = (string) ($this->connection->getParams()['path'] ?? '');
        if ($path === '' || !is_file($path)) {
            $io->note('In-memory or non-file database: no backup.');

            return true;
        }
        $dir = dirname($path) . '/backups';
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            $io->error(sprintf('Cannot create the backup folder %s: nothing was run.', $dir));

            return false;
        }
        $target = sprintf('%s/%s-before-migration-%s.sqlite', $dir, pathinfo($path, PATHINFO_FILENAME), date('Y-m-d_His'));
        try {
            $this->connection->executeStatement('VACUUM INTO ' . $this->connection->quote($target));
        } catch (Throwable $e) {
            $io->error('Backup failed, nothing was run: ' . $e->getMessage());

            return false;
        }
        $io->writeln(sprintf('Backup: %s', $target));

        return true;
    }

    private static function short(string $version): string
    {
        return substr(strrchr($version, '\\') ?: $version, 1) ?: $version;
    }
}
