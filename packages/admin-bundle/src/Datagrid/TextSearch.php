<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Datagrid;

use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\ORM\QueryBuilder;

/**
 * "Contains this text" conditions of the list search, the autocomplete and the text filters. Case is ignored; in
 * Arabic, so are vowel marks, Quranic signs and tatweel, and the forms of alef (أ إ آ ٱ → ا), alef maqsura (ى → ي)
 * and ta marbuta (ة → ه) match: "موسى" finds "مُوسَى". Only the compared text is changed, in the query; what is stored is never touched.
 * % and _ typed by the user are ordinary characters.
 *
 * Call bind() once per searched text, then contains() for each column. A TranslatableAdapter of your own uses
 * contains() with the parameter it receives.
 */
final class TextSearch
{
    /** Arabic letters compared as another one. */
    public const array LETTERS = ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ى' => 'ي', 'ة' => 'ه'];

    /** Ignored characters, as code point ranges: Arabic signs and vowel marks, tatweel, Quranic annotation. */
    private const array IGNORED = [[0x0610, 0x061A], [0x0640, 0x0640], [0x064B, 0x065F], [0x0670, 0x0670], [0x06D6, 0x06DC], [0x06DF, 0x06E4], [0x06E7, 0x06E8], [0x06EA, 0x06ED]];

    /** The text as it is compared: lowercase, Arabic simplified. */
    public static function normalize(string $text): string
    {
        /** @var array<string, string>|null $map */
        static $map = null;
        $map ??= self::LETTERS + array_fill_keys(self::ignored(), '');

        return strtr(mb_strtolower($text), $map);
    }

    /** Sets the query parameter for a searched text; false, and no parameter, when there is nothing to search. */
    public static function bind(QueryBuilder $query, string $parameter, string $text): bool
    {
        $text = trim(self::normalize($text));
        if ($text === '') {
            return false;
        }
        $query->setParameter($parameter, '%' . strtr($text, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%');

        return true;
    }

    /** DQL condition: the expression (e.g. "entity.title") contains the text given to bind(). */
    public static function contains(QueryBuilder $query, string $expression, string $parameter): string
    {
        $pattern = $query->getParameter($parameter)?->getValue();
        $function = 'LOWER';
        // Without an Arabic letter in the searched text, marks in the column cannot matter: keep the plain query.
        if (\is_string($pattern) && preg_match('/\p{Arabic}/u', $pattern) === 1) {
            $function = SearchTextFunction::NAME;
            self::register($query);
        }

        return \sprintf("%s(%s) LIKE :%s ESCAPE '!'", $function, $expression, $parameter);
    }

    /**
     * @internal
     *
     * @return list<string> the ignored characters
     */
    public static function ignored(): array
    {
        $characters = [];
        foreach (self::IGNORED as [$first, $last]) {
            array_push($characters, ...array_map(mb_chr(...), range($first, $last)));
        }

        return array_values(array_filter($characters, \is_string(...)));
    }

    /** The DQL function, and on SQLite, which cannot do this in SQL, the PHP function it calls. */
    private static function register(QueryBuilder $query): void
    {
        $manager = $query->getEntityManager();
        $manager->getConfiguration()->addCustomStringFunction(SearchTextFunction::NAME, SearchTextFunction::class);
        $connection = $manager->getConnection();
        if (!$connection->getDatabasePlatform() instanceof SQLitePlatform) {
            return;
        }
        $native = $connection->getNativeConnection();
        // Only for a searched text with an Arabic letter, so a value without one never matches: no need to simplify it.
        // These bytes start every Arabic character in UTF-8 (and others).
        $callback = static fn (mixed $value): ?string => \is_string($value) ? (preg_match('/[\xD8-\xDD\xE0\xEF\xF0]/', $value) === 1 ? self::normalize($value) : '') : null;
        match (true) {
            $native instanceof \Pdo\Sqlite => $native->createFunction(SearchTextFunction::NAME, $callback, 1, \Pdo\Sqlite::DETERMINISTIC),
            $native instanceof \SQLite3 => $native->createFunction(SearchTextFunction::NAME, $callback, 1, \SQLITE3_DETERMINISTIC),
            default => throw new \LogicException(\sprintf('Searching Arabic text needs the pdo_sqlite or sqlite3 driver, not %s.', get_debug_type($native))),
        };
    }
}
