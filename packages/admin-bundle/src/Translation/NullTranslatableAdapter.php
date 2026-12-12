<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Translation;

use Doctrine\ORM\QueryBuilder;
use AjroudSoftwares\AdminBundle\Config\AdminSettings;

/**
 * Used when no translation system is installed: no field is translatable.
 *
 * @internal
 */
final readonly class NullTranslatableAdapter implements TranslatableAdapter
{
    public function __construct(private AdminSettings $settings)
    {
    }

    public function defaultLocale(): string
    {
        return $this->settings->defaultContentLocale();
    }

    public function translatableFields(string $class): array
    {
        return [];
    }

    public function useDefaultLocale(): void
    {
    }

    public function load(object $entity): array
    {
        return [];
    }

    public function save(object $entity, string $field, string $locale, ?string $value): void
    {
    }

    public function searchCondition(QueryBuilder $query, string $alias, string $class, string $field, string $parameter): ?string
    {
        return null;
    }
}
