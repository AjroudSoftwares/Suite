<?php

declare(strict_types=1);

namespace App\Command;

use AjroudSoftwares\AdminBundle\Export\ProfileExporter;
use AjroudSoftwares\AdminBundle\Import\ProfileStore;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Runs a saved export profile of an admin (Export → Choose columns and format…, then Save) and writes the file: for
 * scripts, cron jobs and agents (MCP ops_run). The profile's period is computed on the day it runs, so "last month"
 * exports last month every time.
 */
#[AsCommand(name: 'app:exchange:export', description: 'Write the file of a saved export profile (columns, format, period)')]
final readonly class ExchangeExportCommand
{
    public function __construct(
        private ProfileExporter $exporter,
        private ProfileStore $profiles,
        private ResourceRegistry $registry,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Admin name, as in its URL (/admin/<name>): invoice, expense, client…')]
        string $admin,
        #[Argument('Export profile name (empty: lists the profiles of the admin)')]
        string $profile = '',
        #[Option('File to write (default: <admin>-<date>.<format> in the current folder); "-" writes to the output')]
        ?string $output = null,
        #[Option('Only the records matching this search, as in the list')]
        ?string $search = null,
    ): int {
        if (!$this->registry->has($admin)) {
            $io->error(\sprintf('No admin "%s". Admins: %s.', $admin, implode(', ', array_keys($this->registry->all()))));

            return Command::INVALID;
        }
        $names = $this->profiles->names($admin, ProfileStore::EXPORT);
        $settings = $profile !== '' ? $this->profiles->load($admin, ProfileStore::EXPORT, $profile) : null;
        if ($settings === null) {
            $io->writeln($names !== [] ? 'Export profiles of ' . $admin . ': ' . implode(', ', $names) : 'No export profile for ' . $admin . ' yet: save one from its Export page.');

            return $profile === '' ? Command::SUCCESS : Command::FAILURE;
        }
        $file = $this->exporter->export($admin, $settings, $search !== null ? ['q' => $search] : []);
        if ($output === '-') {
            $io->write($file->content);

            return Command::SUCCESS;
        }
        $path = $output ?? $file->filename;
        if (file_put_contents($path, $file->content) === false) {
            $io->error(\sprintf('Cannot write %s.', $path));

            return Command::FAILURE;
        }
        $io->success(\sprintf('%s written: %d records.', $path, $file->rows));

        return Command::SUCCESS;
    }
}
