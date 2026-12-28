<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Functional;

use AjroudSoftwares\AdminBundle\Tests\AccessibilityRules;

final class AccessibilityTest extends PublishingTestCase
{
    /** Every kind of page, read from left to right and from right to left. */
    public function testEveryPageCanBeUsedWithAKeyboardAndAScreenReader(): void
    {
        $this->as('admin');
        $guide = $this->id('Published guide');
        $problems = [];
        foreach (['en' => 'ltr', 'ar' => 'rtl'] as $locale => $direction) {
            foreach ([
                '/admin/', '/admin/article', '/admin/article?q=nothing-has-this', '/admin/article/new', '/admin/article/1', '/admin/article/1/edit', '/admin/article/1/delete',
                '/admin/article/export/custom', '/admin/article/import', '/admin/category', '/admin/guide', "/admin/guide/$guide", "/admin/guide/$guide/edit", "/admin/guide/$guide/history",
                "/admin/guide/$guide/source", '/admin/guide-comment', '/admin/media-library', '/admin/two-factor',
            ] as $url) {
                $page = $this->browser->request('GET', $url . (str_contains($url, '?') ? '&' : '?') . '_locale=' . $locale);
                $this->assertResponseIsSuccessful($url);
                $this->assertSame([$locale, $direction], [$page->filter('html')->attr('lang'), $page->filter('html')->attr('dir')], $url);
                foreach (AccessibilityRules::problems($page) as $problem) {
                    $problems[] = "$locale $url: $problem";
                }
            }
        }
        $this->assertSame([], $problems);
    }
}
