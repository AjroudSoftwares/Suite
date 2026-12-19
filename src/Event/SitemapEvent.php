<?php

declare(strict_types=1);

namespace App\Event;

/**
 * Dispatched while /sitemap.xml is built: a module lists its public pages (BotController). Give the absolute URL of
 * each language version; every version is listed with the others as hreflang alternates.
 */
final class SitemapEvent
{
    /** @var list<array<string, string>> */
    private array $pages = [];

    /** @param array<string, string> $alternates locale => absolute URL */
    public function addPage(array $alternates): void
    {
        if ($alternates !== []) {
            $this->pages[] = $alternates;
        }
    }

    /** @return list<array<string, string>> */
    public function pages(): array
    {
        return $this->pages;
    }
}
