<?php

declare(strict_types=1);

namespace App\Command;

use App\Event\TickEvent;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/** Runs the scheduled work of the app and its modules (TickEvent). Run it every hour: the "tick" WebJob does. */
#[AsCommand(name: 'app:tick', description: 'Run the scheduled work of the app and its modules (scheduled exports…); run it every hour')]
final readonly class TickCommand
{
    public function __construct(private EventDispatcherInterface $dispatcher)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Option('Pretend it is this time (tests, catching up), e.g. "2026-12-31 08:00"')] ?string $at = null): int
    {
        $now = new \DateTimeImmutable($at ?? 'now');
        $event = $this->dispatcher->dispatch(new TickEvent($now));
        foreach ($event->reports() as $line) {
            $io->writeln($line);
        }
        $io->writeln(\sprintf('Tick %s: %d report(s).', $now->format('Y-m-d H:i'), \count($event->reports())));

        return Command::SUCCESS;
    }
}
