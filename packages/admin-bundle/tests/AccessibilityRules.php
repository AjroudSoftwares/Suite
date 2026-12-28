<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests;

use Symfony\Component\DomCrawler\Crawler;

/**
 * What a program can check of WCAG 2.2 in the HTML of a page. It does not replace a try with a keyboard and a screen
 * reader, and it does not see colors.
 */
final class AccessibilityRules
{
    /** @return list<string> what is wrong, empty when nothing is */
    public static function problems(Crawler $page): array
    {
        $problems = [];
        foreach ($page->filter('template') as $template) {
            $template->parentNode?->removeChild($template); // not on the page until a script copies it
        }
        $html = $page->filter('html');
        foreach (['lang', 'dir'] as $attribute) {
            if ($html->count() === 0 || trim((string) $html->attr($attribute)) === '') {
                $problems[] = "<html> has no $attribute";
            }
        }
        if ($page->filter('title')->count() !== 1 || trim($page->filter('title')->text('')) === '') {
            $problems[] = 'the page has no title';
        }
        if ($page->filter('h1')->count() !== 1) {
            $problems[] = \sprintf('%d <h1> instead of one', $page->filter('h1')->count());
        }
        if ($page->filter('main')->count() !== 1) {
            $problems[] = 'no single <main>';
        }
        $level = 0;
        foreach ($page->filter('h1, h2, h3, h4, h5, h6') as $heading) {
            $next = (int) $heading->nodeName[1];
            if ($next > $level + 1 && $level > 0) {
                $problems[] = \sprintf('<h%d> "%s" comes after <h%d>', $next, trim($heading->textContent), $level);
            }
            $level = $next;
        }

        return [...$problems, ...self::references($page), ...self::names($page)];
    }

    /** @return list<string> */
    private static function references(Crawler $page): array
    {
        $problems = [];
        $ids = array_count_values($page->filter('[id]')->extract(['id']));
        foreach ($ids as $id => $count) {
            if ($count > 1) {
                $problems[] = "id \"$id\" is used $count times";
            }
        }
        foreach (['for', 'aria-labelledby', 'aria-describedby', 'aria-controls'] as $attribute) {
            foreach ($page->filter("[$attribute]")->extract([$attribute]) as $value) {
                foreach (array_diff(preg_split('/\s+/', trim($value)) ?: [], array_map(strval(...), array_keys($ids))) as $missing) {
                    $problems[] = "$attribute=\"$missing\" points to nothing";
                }
            }
        }
        foreach ($page->filter('[tabindex]')->extract(['tabindex']) as $order) {
            if ((int) $order > 0) {
                $problems[] = "tabindex=\"$order\" changes the order of the keyboard";
            }
        }

        return $problems;
    }

    /** @return list<string> */
    private static function names(Crawler $page): array
    {
        $problems = [];
        $page->filter('a[href], button, summary, input:not([type="hidden"]), select, textarea, [role="button"], [contenteditable="true"]')->each(static function (Crawler $element) use ($page, &$problems): void {
            if ($element->closest('[hidden]') === null && self::name($element, $page) === '') {
                $problems[] = 'no name for ' . substr($element->outerHtml(), 0, 160);
            }
        });
        foreach ($page->filter('img:not([alt])') as $image) {
            \assert($image instanceof \DOMElement);
            $problems[] = 'no alt on the image ' . $image->getAttribute('src');
        }
        foreach ($page->filter('svg:not([aria-hidden="true"]):not([aria-label])') as $image) {
            $problems[] = 'an svg is neither named nor hidden from screen readers';
        }
        $page->filter('table')->each(static function (Crawler $table) use (&$problems): void {
            if ($table->filter('th')->count() === 0) {
                $problems[] = 'a table has no header cell';
            }
        });

        return $problems;
    }

    private static function name(Crawler $element, Crawler $page): string
    {
        $names = [$element->attr('aria-label'), $element->attr('title')];
        foreach (preg_split('/\s+/', (string) $element->attr('aria-labelledby'), -1, \PREG_SPLIT_NO_EMPTY) ?: [] as $id) {
            $names[] = $page->filter('[id="' . $id . '"]')->text('');
        }
        if (\in_array($element->nodeName(), ['input', 'select', 'textarea'], true)) {
            $id = $element->attr('id');
            $names[] = $id !== null ? $page->filter('label[for="' . $id . '"]')->text('') : '';
            $names[] = $element->closest('label')?->text('');
            $names[] = \in_array($element->attr('type'), ['submit', 'button'], true) ? $element->attr('value') : '';
        } else {
            $names[] = $element->text('');
            $names = [...$names, ...$element->filter('img[alt], svg[aria-label]')->extract(['alt']), ...$element->filter('svg[aria-label]')->extract(['aria-label'])];
        }

        return trim(implode('', $names));
    }
}
