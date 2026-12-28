<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Command;

use AjroudSoftwares\AdminBundle\Search\SearchIndexer;
use AjroudSoftwares\AdminBundle\Search\SearchUnavailable;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * For what could not be sent when it changed: the engine was down, or a long-running worker made the change.
 *
 * @internal
 */
#[AsCommand('admin:search:sync', 'Send the changes that wait to the search engine (run it every few minutes)')]
final readonly class SearchSyncCommand
{
    public function __construct(private SearchIndexer $indexer)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        try {
            $io->writeln(\sprintf('%d records sent.', $this->indexer->sync()));
        } catch (SearchUnavailable $e) {
            $io->error($e->getMessage());

            return 1;
        }

        return 0;
    }
}
