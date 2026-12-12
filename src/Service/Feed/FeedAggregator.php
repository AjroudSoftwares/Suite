<?php

declare(strict_types=1);

namespace App\Service\Feed;

use AjroudSoftwares\RSSBundle\RSSFeed;
use App\Entity\FeedProvider;
use DateTime;
use Exception;
use Psr\Log\LoggerInterface;

/** Loads a user's RSS feeds and merges them into one list for the My Space page. */
final readonly class FeedAggregator
{
    public function __construct(
        private RSSFeed $feed,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param iterable<FeedProvider> $feeds
     *
     * @return array{articles: list<FeedArticle>, headlines: list<FeedArticle>, categories: array<array-key, int>, sources: array<array-key, int>, featuredCount: int}
     */
    public function load(iterable $feeds, DateTime $since): array
    {
        $articles = [];
        /** @var FeedProvider $feed */
        foreach ($feeds as $feed) {
            try {
                $channel = $this->feed->loadChannel($feed->getLink() ?? throw new Exception('no link'), $since);
                if ($channel === null) {
                    throw new Exception('empty channel');
                }
            } catch (Exception $e) {
                $this->logger->error('Error while loading feed ' . $feed->getLink(), ['error' => $e->getMessage()]);
                continue;
            }
            $categories = array_values(array_unique(
                $feed->getCategories()->map(static fn($c) => mb_convert_case((string) $c->getTitle(), MB_CASE_TITLE))->toArray()
            ));
            foreach ($channel->getItems() as $item) {
                $article = FeedArticle::fromItem($item, $categories, (bool) $feed->isImportant());
                if ($article !== null) {
                    $articles[$article->url] ??= $article; // the same story is often in several feeds
                }
            }
        }
        $articles = array_values($articles);
        // newest first
        usort($articles, static fn(FeedArticle $a, FeedArticle $b) => $b->publishedAt <=> $a->publishedAt);

        $count = static function (array $names): array {
            $counts = array_count_values($names);
            arsort($counts);

            return $counts;
        };

        // Top stories: newest important articles with a picture, at most two per source.
        $headlines = $perSource = [];
        foreach ($articles as $article) {
            $perSource[$article->source] ??= 0;
            if ($article->featured && $article->image !== null && $perSource[$article->source] < 2) {
                ++$perSource[$article->source];
                $headlines[] = $article;
            }
        }

        return [
            'articles' => $articles,
            'headlines' => array_slice($headlines, 0, 5),
            'categories' => $count(array_merge(...array_map(static fn(FeedArticle $a) => $a->categories, $articles))),
            'sources' => $count(array_map(static fn(FeedArticle $a) => $a->source, $articles)),
            'featuredCount' => count(array_filter($articles, static fn(FeedArticle $a) => $a->featured)),
        ];
    }

    public function clearCache(): int
    {
        return $this->feed->clearCache();
    }
}
