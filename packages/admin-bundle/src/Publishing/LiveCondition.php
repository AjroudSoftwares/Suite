<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Publishing;

use AjroudSoftwares\AdminBundle\Config\PublishingRules;
use AjroudSoftwares\AdminBundle\Form\TranslationFields;
use AjroudSoftwares\AdminBundle\Publishing\Entity\LanguageState;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\QueryBuilder;

/**
 * DQL conditions on the state of records.
 *
 * @internal
 */
final readonly class LiveCondition
{
    public function __construct(private TranslationFields $translations)
    {
    }

    /**
     * Records in one of these places in a language.
     *
     * @param ClassMetadata<object>  $metadata of the records
     * @param non-empty-list<string> $places
     */
    public function in(QueryBuilder $query, string $alias, ClassMetadata $metadata, PublishingRules $rules, array $places, string $locale): string
    {
        return !$rules->isPerLanguage() || $locale === $this->translations->defaultLocale()
            ? $this->own($query, $alias, $rules, $places)
            : $this->language($query, $alias, $metadata, $places, $locale);
    }

    /**
     * The list's filter: records in this place in at least one language.
     *
     * @param ClassMetadata<object> $metadata
     */
    public function filter(QueryBuilder $query, string $alias, ClassMetadata $metadata, PublishingRules $rules, string $place): void
    {
        $query->andWhere($this->own($query, $alias, $rules, [$place]) . ($rules->isPerLanguage() ? ' OR ' . $this->language($query, $alias, $metadata, [$place], null) : ''));
    }

    /** @param non-empty-list<string> $places */
    private function own(QueryBuilder $query, string $alias, PublishingRules $rules, array $places): string
    {
        $parameter = self::parameter($query);
        $query->setParameter($parameter, $places);

        return \sprintf('%s.%s IN (:%s)', $alias, $rules->field, $parameter);
    }

    /**
     * @param ClassMetadata<object>  $metadata
     * @param non-empty-list<string> $places
     */
    private function language(QueryBuilder $query, string $alias, ClassMetadata $metadata, array $places, ?string $locale): string
    {
        $name = self::parameter($query);
        $query->setParameter($name . '_class', $metadata->rootEntityName)->setParameter($name . '_places', $places);
        if ($locale !== null) {
            $query->setParameter($name . '_locale', $locale);
        }

        return \sprintf(
            'EXISTS (SELECT %1$s.id FROM %2$s %1$s WHERE %1$s.entity = :%1$s_class AND %1$s.record = CONCAT(%3$s.%4$s, \'\')%5$s AND %1$s.place IN (:%1$s_places))',
            $name,
            LanguageState::class,
            $alias,
            $metadata->getSingleIdentifierFieldName(),
            $locale !== null ? \sprintf(' AND %1$s.locale = :%1$s_locale', $name) : '',
        );
    }

    /** A name no other condition of the query uses. */
    private static function parameter(QueryBuilder $query): string
    {
        return 'admin_live_' . \count($query->getParameters());
    }
}
