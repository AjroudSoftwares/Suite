<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Search;

use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;

/**
 * The search of your site: records of an admin that calls $config->siteSearch(), best first. Each record is read from
 * the database and must be public at that moment, even if the engine is behind. See docs/how-to/search-your-site.md.
 */
final readonly class SiteSearch
{
    private const int MAX_LENGTH = 200;

    public function __construct(private SearchEngine $engine, private SearchIndexer $indexer, private ResourceRegistry $registry)
    {
    }

    /**
     * @param string      $admin  name of the admin ("guide")
     * @param string|null $locale the visitor's language; null: the main one
     *
     * @throws SearchUnavailable
     */
    public function search(string $admin, string $text, ?string $locale = null, int $limit = 20, int $offset = 0): SearchResult
    {
        $resource = $this->registry->get($admin);
        $rules = $resource->config->getSiteSearch() ?? throw new \LogicException(\sprintf('Admin "%s" does not call $config->siteSearch().', $admin));
        $locale ??= $this->indexer->locales()[0];
        $text = SearchIndexer::clean(mb_substr(mb_scrub($text), 0, self::MAX_LENGTH));
        if ($text === '' || !\in_array($locale, $this->indexer->locales(), true)) {
            return new SearchResult([], 0);
        }
        $found = $this->engine->find(SearchIndexer::index($resource, $locale), $text, $rules->fields, $locale, max(1, min(100, $limit)), max(0, $offset));
        $records = $found->texts !== [] ? $this->indexer->load($resource, array_map(strval(...), array_keys($found->texts))) : [];
        $hits = [];
        foreach ($found->texts as $id => $texts) {
            $record = $records[$id] ?? null;
            if ($record !== null && $this->indexer->isPublic($resource, $record, $locale)) {
                $hits[] = new SearchHit($record, array_map(self::html(...), $texts));
            }
        }

        return new SearchResult($hits, max(\count($hits), $found->total - \count($found->texts) + \count($hits)));
    }

    private static function html(string $text): string
    {
        return str_replace([EngineResult::MARK, EngineResult::UNMARK], ['<mark>', '</mark>'], htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE));
    }
}
