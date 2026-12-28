<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Command;

use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Search\SearchIndexer;
use AjroudSoftwares\AdminBundle\Search\SearchUnavailable;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;

/** @internal */
#[AsCommand('admin:search:index', 'Fill the search engine again, from nothing')]
final readonly class SearchIndexCommand
{
    public function __construct(private ResourceRegistry $registry, private SearchIndexer $indexer)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Admin name (e.g. "article"); all those with siteSearch() when absent')] ?string $admin = null): int
    {
        $names = array_filter(array_keys($this->registry->all()), fn (string $name): bool => ($admin === null || $name === $admin) && $this->registry->get($name)->config->getSiteSearch() !== null);
        if ($names === []) {
            $io->error($admin === null ? 'No admin calls $config->siteSearch().' : \sprintf('No admin "%s" calls $config->siteSearch().', $admin));

            return 1;
        }
        try {
            foreach ($names as $name) {
                $io->writeln(\sprintf('%s: %d records read.', $name, $this->indexer->rebuild($this->registry->get($name))));
            }
        } catch (SearchUnavailable $e) {
            $io->error($e->getMessage());

            return 1;
        }

        return 0;
    }
}
