<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Publishing;

/**
 * What changed between two texts, word by word.
 *
 * @internal
 */
final class TextDiff
{
    public const string SAME = 'same';
    public const string REMOVED = 'removed';
    public const string ADDED = 'added';
    /** Largest table of words compared; beyond it the texts are compared line by line, then as one block. */
    private const int MAX_CELLS = 1_000_000;

    /** @return list<array{string, string}> kind and text, in reading order */
    public static function compare(string $before, string $after): array
    {
        foreach (['/(\s+)/u', '/(\R)/u'] as $separator) {
            $old = self::split($separator, $before);
            $new = self::split($separator, $after);
            $start = 0;
            while (isset($old[$start], $new[$start]) && $old[$start] === $new[$start]) {
                ++$start;
            }
            $end = 0;
            while ($end < min(\count($old), \count($new)) - $start && $old[\count($old) - 1 - $end] === $new[\count($new) - 1 - $end]) {
                ++$end;
            }
            $oldMiddle = \array_slice($old, $start, \count($old) - $start - $end);
            $newMiddle = \array_slice($new, $start, \count($new) - $start - $end);
            if (\count($oldMiddle) * \count($newMiddle) <= self::MAX_CELLS) {
                return self::merge([
                    [self::SAME, implode('', \array_slice($old, 0, $start))],
                    ...self::middle($oldMiddle, $newMiddle),
                    [self::SAME, $end > 0 ? implode('', \array_slice($old, -$end)) : ''],
                ]);
            }
        }

        return self::merge([[self::REMOVED, $before], [self::ADDED, $after]]);
    }

    /** @return list<string> the words and what separates them */
    private static function split(string $separator, string $text): array
    {
        return preg_split($separator, $text, -1, \PREG_SPLIT_DELIM_CAPTURE | \PREG_SPLIT_NO_EMPTY) ?: ($text !== '' ? [$text] : []);
    }

    /**
     * Longest common subsequence.
     *
     * @param list<string> $old
     * @param list<string> $new
     *
     * @return list<array{string, string}>
     */
    private static function middle(array $old, array $new): array
    {
        $rows = [array_fill(0, \count($new) + 1, 0)];
        foreach ($old as $i => $word) {
            $row = [0];
            foreach ($new as $j => $other) {
                $row[] = $word === $other ? $rows[$i][$j] + 1 : max($rows[$i][$j + 1], $row[$j]);
            }
            $rows[] = $row;
        }
        $parts = [];
        $i = \count($old);
        $j = \count($new);
        while ($i > 0 || $j > 0) {
            if ($i > 0 && $j > 0 && $old[$i - 1] === $new[$j - 1]) {
                $parts[] = [self::SAME, $old[--$i]];
                --$j;
            } elseif ($j > 0 && ($i === 0 || $rows[$i][$j - 1] >= $rows[$i - 1][$j])) {
                $parts[] = [self::ADDED, $new[--$j]];
            } else {
                $parts[] = [self::REMOVED, $old[--$i]];
            }
        }

        return array_reverse($parts);
    }

    /**
     * Joins neighbours of the same kind.
     *
     * @param list<array{string, string}> $parts
     *
     * @return list<array{string, string}>
     */
    private static function merge(array $parts): array
    {
        $merged = [];
        foreach ($parts as [$kind, $text]) {
            $last = array_key_last($merged);
            if ($text === '') {
                continue;
            }
            if ($last !== null && $merged[$last][0] === $kind) {
                $merged[$last][1] .= $text;
            } else {
                $merged[] = [$kind, $text];
            }
        }

        return $merged;
    }
}
