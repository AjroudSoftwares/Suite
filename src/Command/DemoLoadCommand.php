<?php

declare(strict_types=1);

namespace App\Command;

use App\Demo\DemoData;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Fills the install with the demo company's data (and the demo / demo admin), to try the suite or run the public
 * demo. --reset first deletes every business record: allowed only on a demo install (SUITE_DEMO=1), never by
 * accident on a real one. The demo's nightly job runs it with --reset.
 */
#[AsCommand(name: 'suite:demo:load', description: 'Load the demo company data (--reset empties business data first, demo installs only)')]
final readonly class DemoLoadCommand
{
    public function __construct(
        private DemoData $demo,
        #[Autowire('%env(bool:default::SUITE_DEMO)%')]
        private bool $demoInstall,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Delete every quote, invoice, client, expense… first (needs SUITE_DEMO=1)')]
        bool $reset = false,
    ): int {
        if ($reset) {
            if (!$this->demoInstall) {
                $io->error('--reset deletes all business data: it only runs on a demo install (SUITE_DEMO=1).');

                return Command::FAILURE;
            }
            $this->demo->reset();
        }
        $counts = $this->demo->load();
        $io->table(['Records', 'Count'], array_map(null, array_keys($counts), array_values($counts)));
        $io->success(\sprintf('Demo data loaded. Admin login: %s / %s.', DemoData::LOGIN, DemoData::LOGIN));

        return Command::SUCCESS;
    }
}
