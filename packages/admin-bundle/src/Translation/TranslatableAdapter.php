<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Translation;

use Doctrine\ORM\QueryBuilder;

/**
 * Reads and writes the translations of an entity's fields, whatever stores them. The entity's own columns hold the
 * default locale (defaultLocale()); the adapter handles the other locales of ajroud_admin.content_locales.
 * Implementations: GedmoTranslatableAdapter (Gedmo Translatable), NullTranslatableAdapter (no translations).
 * Replace the service alias to support another system (docs/how-to/translate-fields.md).
 */
interface TranslatableAdapter
{
    /**
     * Names of the translatable fields of an entity class, [] when none.
     *
     * @param class-string $class
     *
     * @return list<string>
     */
    public function translatableFields(string $class): array;

    /** The locale stored in the entity's own columns (for Gedmo: its default locale). */
    public function defaultLocale(): string;

    /**
     * Makes the entity columns read and write the default content locale for the rest of the request, so that
     * forms and lists never show a translation in place of the original.
     */
    public function useDefaultLocale(): void;

    /**
     * Translations of a record, without the default locale.
     *
     * @return array<string, array<string, ?string>> locale => field => value
     */
    public function load(object $entity): array;

    /** Stores one translation; an empty value removes it, so the default locale shows instead. */
    public function save(object $entity, string $field, string $locale, ?string $value): void;

    /**
     * A DQL condition true when a translation of $field (any locale) contains the search text, or null when the
     * field's translations cannot be searched. The list search and the text
     * filters OR it with the column's own condition. Compare with TextSearch::contains($query, $column, $parameter),
     * so that Arabic text and escaped characters are handled as in the column.
     *
     * @param class-string $class     the record's class, selected as $alias
     * @param string       $parameter name of the query parameter set by TextSearch::bind()
     */
    public function searchCondition(QueryBuilder $query, string $alias, string $class, string $field, string $parameter): ?string;
}
