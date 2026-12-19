<?php

declare(strict_types=1);

namespace App\Command;

use App\Export\DataExport;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/** The full export of Paramètres → Sauvegardes, from the command line (scripts, migrations to another host). */
#[AsCommand(name: 'app:export', description: 'Export everything (database, every resource as JSON and CSV, uploads) to a zip')]
final readonly class ExportCommand
{
    public function __construct(private DataExport $export)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Zip file to write')]
        string $file = 'suite-export.zip',
    ): int {
        $result = $this->export->create($file);
        $io->table(['Resource', 'Records'], array_map(null, array_keys($result['resources']), array_values($result['resources'])));
        $io->success(\sprintf('%s written: %d records, %d uploaded files%s.', $file, array_sum($result['resources']), $result['uploads'], $result['uploadsSkipped'] ? ' (left out, too big)' : ''));

        return Command::SUCCESS;
    }
}
