<?php

declare(strict_types=1);

namespace App\Command;

use App\Backup\FullRestore;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Puts back a zip made by app:export or Paramètres → Sauvegardes → Tout exporter. Run it as the web server's user. */
#[AsCommand(name: 'app:restore', description: 'Restore a full export (database and uploads) into this install')]
final readonly class RestoreCommand
{
    public function __construct(private FullRestore $restore)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        InputInterface $input,
        #[Argument('Zip file made by app:export')]
        string $file,
        #[Option('Only check the file, change nothing')]
        bool $check = false,
        #[Option('Replace the records this install already holds (its database is backed up first)')]
        bool $replace = false,
    ): int {
        if (!is_file($file)) {
            $io->error(\sprintf('No file "%s".', $file));

            return Command::FAILURE;
        }
        $found = $this->restore->check($file);
        if ($found['problems'] !== []) {
            $io->error($found['problems']);

            return Command::FAILURE;
        }
        $io->table(['Records', 'Count'], array_map(null, array_keys($found['records']), array_values($found['records'])));
        $io->writeln(\sprintf('%d uploaded files.', $found['uploads']));
        array_map($io->note(...), $found['notes']);
        if ($check) {
            $io->success('This file can be restored. Nothing was changed.');

            return Command::SUCCESS;
        }
        if (!$replace && !$this->restore->isEmpty()) {
            $io->error('This install already holds records. To replace them all with the file, add --replace.');

            return Command::FAILURE;
        }
        if ($replace && !$io->confirm('Everything in this install will be replaced. Continue?', !$input->isInteractive())) {
            return Command::FAILURE;
        }
        $result = $this->restore->restore($file, $replace);
        if ($result['skipped'] !== []) {
            $io->warning(['Files left out, not images or documents:', ...\array_slice($result['skipped'], 0, 20)]);
        }
        $io->success(\sprintf('Restored, with %d files. The previous database is in %s.', $result['uploads'], $result['backup']));
        $io->writeln('Now run <info>php bin/console app:migrate</info>, then <info>php bin/console cache:clear</info>. Log in with the accounts of the restored install.');

        return Command::SUCCESS;
    }
}
