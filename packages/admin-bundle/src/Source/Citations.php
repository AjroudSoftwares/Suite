<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Source;

/**
 * The marks writers put in a text: "[^2]" cites the source number 2, "[source?]" says that one is missing.
 *
 * @internal
 */
final class Citations
{
    private const string CITE = '/\[\^(\d{1,4})\]/';
    private const string MISSING = '/\[source\?\]/i';

    /** @return list<int> numbers of the sources a text cites */
    public static function numbers(string $text): array
    {
        preg_match_all(self::CITE, $text, $matches);

        return array_values(array_unique(array_map(intval(...), $matches[1])));
    }

    public static function hasMissing(string $text): bool
    {
        return preg_match(self::MISSING, $text) === 1;
    }

    /**
     * Links the marks of a text to the list of sources (ids "source-2"); marks without a source are removed.
     *
     * @param string    $html    already safe
     * @param list<int> $numbers of the sources there are
     */
    public static function link(string $html, array $numbers): string
    {
        $html = (string) preg_replace_callback(self::CITE, static fn (array $match): string => \in_array((int) $match[1], $numbers, true)
            ? \sprintf('<sup class="citation"><a href="#source-%1$d">%1$d</a></sup>', (int) $match[1])
            : '', $html);

        return (string) preg_replace(self::MISSING, '', $html);
    }
}
