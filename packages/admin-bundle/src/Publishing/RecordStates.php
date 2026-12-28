<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Publishing;

use AjroudSoftwares\AdminBundle\Config\PublishingRules;
use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Form\TranslationFields;
use AjroudSoftwares\AdminBundle\Publishing\Entity\LanguageState;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Search\SearchQueue;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;

/**
 * Reads and writes the state of a record in each language: the main language in the record's own column, the others in
 * the admin_language_state table.
 *
 * @internal
 */
final class RecordStates
{
    /** @var \WeakMap<object, array<string, string>> states in the other languages, as stored */
    private \WeakMap $stored;

    public function __construct(
        private readonly EntityManagerInterface $manager,
        private readonly ResourceRegistry $registry,
        private readonly ListQuery $lists,
        private readonly TranslationFields $translations,
        private readonly PropertyAccessorInterface $properties,
        private readonly Workflows $workflows,
        private readonly ?SearchQueue $search = null,
    ) {
        $this->stored = new \WeakMap();
    }

    /** @return non-empty-list<string> languages that have a state of their own, the main one first */
    public function locales(PublishingRules $rules): array
    {
        return [$this->translations->defaultLocale(), ...($rules->isPerLanguage() ? $this->translations->otherLocales() : [])];
    }

    /** @return non-empty-array<string, string> language => place, the main language first */
    public function places(AdminResource $resource, object $record): array
    {
        $rules = self::rules($resource);
        $places = [];
        foreach ($this->locales($rules) as $locale) {
            $places[$locale] = $this->place($resource, $record, $locale);
        }

        return $places;
    }

    /** Whether a language other than the main one was ever given a state. */
    public function has(AdminResource $resource, object $record, string $locale): bool
    {
        return isset($this->stored($resource, $record)[$locale]);
    }

    public function place(AdminResource $resource, object $record, string $locale): string
    {
        $rules = self::rules($resource);
        if ($locale === $this->translations->defaultLocale()) {
            $value = $this->properties->getValue($record, $rules->field);
            $place = $value instanceof \BackedEnum ? $value->value : $value;
        } else {
            $place = $this->stored($resource, $record)[$locale] ?? null;
        }

        return \is_scalar($place) && $place !== '' ? (string) $place : $this->workflows->initial($rules);
    }

    /** @return list<string> languages in which the record is public */
    public function live(AdminResource $resource, object $record): array
    {
        return array_keys(array_filter($this->places($resource, $record), self::rules($resource)->isLive(...)));
    }

    /** In the main language the record is changed but not saved; in the others the state is written at once. */
    public function set(AdminResource $resource, object $record, string $locale, string $place): void
    {
        $rules = self::rules($resource);
        $class = $this->registry->classMetadata($resource->metadata->entity);
        if ($locale === $this->translations->defaultLocale()) {
            $enum = $class->getFieldMapping($rules->field)->enumType;
            $this->properties->setValue($record, $rules->field, $enum !== null ? $enum::from($place) : $place);

            return;
        }
        $stored = $this->stored($resource, $record);
        $key = ['entity' => $class->rootEntityName, 'record' => $this->lists->identifierValue($resource, $record), 'locale' => $locale];
        isset($stored[$locale])
            ? $this->manager->getConnection()->update('admin_language_state', ['place' => $place], $key)
            : $this->manager->getConnection()->insert('admin_language_state', $key + ['place' => $place]);
        $this->stored[$record] = [$locale => $place] + $stored;
        $this->search?->add($class->rootEntityName, $key['record']);
    }

    /**
     * Reads the states of the records of a list in one query.
     *
     * @param list<object> $records
     */
    public function preload(AdminResource $resource, array $records): void
    {
        if ($resource->config->getPublishing()?->isPerLanguage() !== true || $records === []) {
            return;
        }
        $byId = [];
        foreach ($records as $record) {
            $byId[$this->lists->identifierValue($resource, $record)] = $record;
            $this->stored[$record] = [];
        }
        foreach ($this->rows($resource, array_map(strval(...), array_keys($byId))) as $state) {
            $this->stored[$byId[$state->record]] = [$state->locale => $state->place] + $this->stored[$byId[$state->record]];
        }
    }

    private static function rules(AdminResource $resource): PublishingRules
    {
        return $resource->config->getPublishing() ?? throw new \LogicException(\sprintf('Admin "%s" does not call $config->publishing().', $resource->name()));
    }

    /** @return array<string, string> */
    private function stored(AdminResource $resource, object $record): array
    {
        if (!isset($this->stored[$record])) {
            $id = $this->lists->identifierValue($resource, $record);
            if ($id === '') {
                return []; // not saved yet
            }
            $this->stored[$record] = [];
            foreach ($this->rows($resource, [$id]) as $state) {
                $this->stored[$record] = [$state->locale => $state->place] + $this->stored[$record];
            }
        }

        return $this->stored[$record];
    }

    /**
     * @param list<string> $ids
     *
     * @return list<LanguageState>
     */
    private function rows(AdminResource $resource, array $ids): array
    {
        // Written without Doctrine's unit of work, so read again each time instead of from its identity map.
        $rows = $this->manager->createQueryBuilder()->select('s.record, s.locale, s.place, s.entity')->from(LanguageState::class, 's')
            ->where('s.entity = :entity AND s.record IN (:records)')
            ->setParameter('entity', $this->registry->classMetadata($resource->metadata->entity)->rootEntityName)->setParameter('records', $ids)
            ->getQuery()->getArrayResult();
        /** @var list<array{record: string, locale: string, place: string, entity: string}> $rows */

        return array_map(static fn (array $row): LanguageState => new LanguageState($row['entity'], $row['record'], $row['locale'], $row['place']), $rows);
    }
}
