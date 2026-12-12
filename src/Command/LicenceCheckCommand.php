<?php

declare(strict_types=1);

namespace App\Command;

use App\Licence\LicenceCheckIn;
use App\Suite;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Asks the licence server now (the admin does it once a day by itself): licence status and latest release. */
#[AsCommand('suite:licence:check', 'Check the licence and the latest Ajroud Suite release with the licence server')]
final readonly class LicenceCheckCommand
{
    public function __construct(private LicenceCheckIn $checkIn)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        if (!$this->checkIn->isEnabled()) {
            $io->note('The check-in is off (SUITE_LICENCE_CHECK=0).');

            return Command::SUCCESS;
        }
        $saved = $this->checkIn->run();
        if (isset($saved['error'])) {
            $io->error('Check-in failed: ' . $saved['error']);

            return Command::FAILURE;
        }
        $io->definitionList(
            ['Licence' => $saved['licence'] ?? '(none: Community)'],
            ['Status' => $saved['status'] ?? '?'],
            ['This version' => Suite::VERSION],
            ['Latest release' => $saved['latest'] ?? '?'],
        );

        return Command::SUCCESS;
    }
}
