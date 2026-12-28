<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Search;

/** What a SearchEngine found, best first. */
final readonly class EngineResult
{
    /** Around the words that match, in place of tags: the texts are plain and escaped later. */
    public const string MARK = "\u{E000}";
    public const string UNMARK = "\u{E001}";

    /**
     * @param array<array-key, array<string, string>> $texts record id => field => plain text, cut around the matches
     * @param int                                     $total an estimate is enough
     */
    public function __construct(public array $texts, public int $total)
    {
    }
}
