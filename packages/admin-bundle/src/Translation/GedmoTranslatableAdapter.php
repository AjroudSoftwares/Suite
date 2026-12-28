<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Translation;

use AjroudSoftwares\AdminBundle\Config\AdminSettings;
use AjroudSoftwares\AdminBundle\Datagrid\TextSearch;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Gedmo\Translatable\Entity\Repository\TranslationRepository;
use Gedmo\Translatable\Entity\Translation;
use Gedmo\Translatable\TranslatableListener;

/**
 * Gedmo Translatable: fields marked #[Gedmo\Translatable], translations in Gedmo's translation table (the default
 * Translation entity). The listener is found among Doctrine's event listeners, so no service id has to be configured.
 *
 * @internal
 */
final class GedmoTranslatableAdapter implements TranslatableAdapter
{
    /** @var array<class-string, list<string>> */
    private array $fields = [];

    public function __construct(
        private readonly ManagerRegistry $doctrine,
        private readonly AdminSettings $settings,
    ) {
    }

    public function translatableFields(string $class): array
    {
        if (isset($this->fields[$class])) {
            return $this->fields[$class];
        }
        $manager = $this->manager($class);
        $listener = $manager !== null ? $this->listener($manager) : null;
        if ($manager === null || $listener === null) {
            return $this->fields[$class] = [];
        }
        $configuration = $listener->getConfiguration($manager, $class);
        $fields = \is_array($configuration['fields'] ?? null) ? $configuration['fields'] : [];

        return $this->fields[$class] = array_values(array_filter($fields, \is_string(...)));
    }

    /** Gedmo's default locale: never changed here, so the admin and the site agree on what the columns hold. */
    public function defaultLocale(): string
    {
        foreach ($this->listeners() as $listener) {
            return $listener->getDefaultLocale();
        }

        return $this->settings->defaultContentLocale();
    }

    public function useDefaultLocale(): void
    {
        foreach ($this->listeners() as $listener) {
            $listener->setTranslatableLocale($listener->getDefaultLocale());
        }
    }

    public function load(object $entity): array
    {
        $repository = $this->repository($entity);
        if ($repository === null) {
            return [];
        }
        $translations = [];
        foreach ($repository->findTranslations($entity) as $locale => $values) {
            if ($locale !== $this->defaultLocale()) {
                $translations[(string) $locale] = $values;
            }
        }

        return $translations;
    }

    /** Records with a single scalar identifier only (Gedmo stores it as a string in foreignKey). */
    public function searchCondition(QueryBuilder $query, string $alias, string $class, string $field, string $parameter): ?string
    {
        $manager = $this->manager($class);
        if ($manager === null || !\in_array($field, $this->translatableFields($class), true)) {
            return null;
        }
        $metadata = $manager->getClassMetadata($class);
        $identifier = $metadata->getIdentifierFieldNames();
        if (\count($identifier) !== 1 || !\in_array($metadata->getTypeOfField($identifier[0]), ['integer', 'smallint', 'bigint', 'string'], true)) {
            return null;
        }
        $t = 'admin_tr_' . $parameter . '_' . $field; // the search and a filter may look at the same field
        $query->setParameter($t . '_class', array_values(array_unique([$metadata->getName(), $metadata->rootEntityName])));
        $query->setParameter($t . '_field', $field);

        return \sprintf(
            'EXISTS (SELECT %1$s.id FROM %2$s %1$s WHERE %1$s.objectClass IN (:%1$s_class) AND %1$s.field = :%1$s_field AND %1$s.foreignKey = CONCAT(%3$s.%4$s, \'\') AND %5$s)',
            $t,
            Translation::class,
            $alias,
            $identifier[0],
            TextSearch::contains($query, $t . '.content', $parameter),
        );
    }

    public function save(object $entity, string $field, string $locale, ?string $value): void
    {
        $repository = $this->repository($entity);
        $manager = $this->manager($entity::class);
        if ($repository === null || $manager === null || $locale === $this->defaultLocale()) {
            return;
        }
        if ($value !== null && trim($value) !== '') {
            $repository->translate($entity, $field, $locale, $value);

            return;
        }
        $id = $manager->getUnitOfWork()->getSingleIdentifierValue($entity);
        if (!\is_scalar($id)) {
            return; // not stored yet: no translation to remove
        }
        $existing = $repository->findOneBy(['locale' => $locale, 'field' => $field, 'objectClass' => $manager->getClassMetadata($entity::class)->getName(), 'foreignKey' => (string) $id]);
        if ($existing !== null) {
            $manager->remove($existing);
        }
    }

    /** @param class-string $class */
    private function manager(string $class): ?EntityManagerInterface
    {
        $manager = $this->doctrine->getManagerForClass($class);

        return $manager instanceof EntityManagerInterface ? $manager : null;
    }

    /** @return iterable<TranslatableListener> */
    private function listeners(): iterable
    {
        foreach ($this->doctrine->getManagers() as $manager) {
            $listener = $manager instanceof EntityManagerInterface ? $this->listener($manager) : null;
            if ($listener !== null) {
                yield $listener;
            }
        }
    }

    private function listener(EntityManagerInterface $manager): ?TranslatableListener
    {
        foreach ($manager->getEventManager()->getAllListeners() as $listeners) {
            foreach ($listeners as $listener) {
                if ($listener instanceof TranslatableListener) {
                    return $listener;
                }
            }
        }

        return null;
    }

    private function repository(object $entity): ?TranslationRepository
    {
        $manager = $this->manager($entity::class);
        if ($manager === null || $this->translatableFields($entity::class) === []) {
            return null;
        }
        $repository = $manager->getRepository(Translation::class);

        return $repository instanceof TranslationRepository ? $repository : null;
    }
}
