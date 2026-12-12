<?php

namespace App\Tests\Unit\Service\Feed;

use AjroudSoftwares\RSSBundle\Models\Item;
use App\Service\Feed\FeedArticle;
use PHPUnit\Framework\TestCase;

class FeedArticleTest extends TestCase
{
    public function testFeedHtmlIsReducedToPlainText(): void
    {
        $article = FeedArticle::fromItem(
            $this->item('Tom &amp; <b>Jerry</b>', '&lt;img src=x onerror=alert(1)&gt;Hello', 'https://www.example.com/a'),
            ['Tech'],
            true
        );

        $this->assertSame('Tom & Jerry', $article->title);
        $this->assertSame('Hello', $article->excerpt);
        $this->assertSame('example.com', $article->source);
    }

    public function testNonHttpLinksAreDropped(): void
    {
        $this->assertNull(FeedArticle::fromItem($this->item('x', '', 'javascript:alert(1)'), [], false));
    }

    private function item(string $title, string $description, string $link): Item
    {
        return new Item($title, 'Channel', $description, $link, null, null, null, null, null, null, 'Tue, 24 Nov 2026 08:00:00 GMT', null);
    }
}
