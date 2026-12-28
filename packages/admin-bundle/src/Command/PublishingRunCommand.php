<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Command;

use AjroudSoftwares\AdminBundle\Publishing\Schedules;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * For the crontab.
 *
 * @internal
 */
#[AsCommand('admin:publishing:run', 'Make the planned publications whose time has come (run it every few minutes)')]
final readonly class PublishingRunCommand
{
    public function __construct(private Schedules $schedules)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->writeln(\sprintf('%d done.', $this->schedules->run()));

        return 0;
    }
}
