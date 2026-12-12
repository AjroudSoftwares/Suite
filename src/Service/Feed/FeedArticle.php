<?php

declare(strict_types=1);

namespace App\Service\Feed;

use AjroudSoftwares\RSSBundle\Models\Item;
use DateTimeImmutable;
use Exception;

/**
 * One feed item, cleaned for display. Feed content is third-party input: everything here is plain text
 * (no HTML) and every URL is http(s), so templates never need |raw.
 */
final readonly class FeedArticle
{
    private const int EXCERPT_LENGTH = 180;

    /**
     * @param list<string> $categories
     */
    private function __construct(
        public string $title,
        public string $excerpt,
        public string $url,
        public ?string $image,
        public string $source,
        public array $categories,
        public ?DateTimeImmutable $publishedAt,
        public bool $featured,
    )
    {
    }

    /**
     * @param list<string> $categories
     */
    public static function fromItem(Item $item, array $categories, bool $featured): ?self
    {
        $title = self::plainText($item->getTitle());
        $url = self::httpUrl($item->getLink());
        if ($title === '' || $url === null) {
            return null;
        }
        $excerpt = self::plainText($item->getDescription());
        if (mb_strlen($excerpt) > self::EXCERPT_LENGTH) {
            $excerpt = rtrim(mb_substr($excerpt, 0, self::EXCERPT_LENGTH)) . '…';
        }
        $enclosure = $item->getEnclosure();
        $image = $enclosure !== null && !preg_match('#^(audio|video)/#', (string) $enclosure->getType())
            ? self::httpUrl($enclosure->getUrl())
            : null;

        return new self(
            $title,
            $excerpt,
            $url,
            $image ?? self::httpUrl($item->getMedia()[0] ?? null),
            (string) preg_replace('/^(www|feeds|rss)\./', '', (string) parse_url($url, PHP_URL_HOST)),
            $categories,
            self::date($item->getPubDate()),
            $featured,
        );
    }

    private static function plainText(?string $html): string
    {
        // Some feeds escape their HTML twice: decode, strip, then decode what was inside.
        $text = strip_tags(html_entity_decode((string) $html, ENT_QUOTES | ENT_HTML5));
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    private static function httpUrl(?string $url): ?string
    {
        $url = trim((string) $url);

        return preg_match('#^https?://[^/]#i', $url) ? $url : null;
    }

    private static function date(?string $date): ?DateTimeImmutable
    {
        try {
            return $date === null || trim($date) === '' ? null : new DateTimeImmutable($date);
        } catch (Exception) {
            return null;
        }
    }
}
