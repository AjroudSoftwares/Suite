<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Datagrid;

use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Field\FieldType;
use AjroudSoftwares\AdminBundle\Field\Page;
use AjroudSoftwares\AdminBundle\Publishing\LiveCondition;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Translation\TranslatableAdapter;
use Doctrine\DBAL\Types\ConversionException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\OffsetPaginator;
use Doctrine\ORM\Tools\Pagination\Window;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\HttpFoundation\Request;

/**
 * Builds the queries of an admin: the list (search, filters, sort, page) and the lookup of one record. Both apply
 * Admin::query(), so a record outside the admin's scope can be neither listed nor opened.
 *
 * @internal
 */
final readonly class ListQuery
{
    public const string ALIAS = 'entity';

    public function __construct(
        private ManagerRegistry $doctrine,
        private FilterApplier $filters,
        private TranslatableAdapter $translations,
        private ?LiveCondition $states = null,
    ) {
    }

    public function list(AdminResource $resource, Request $request): ListResult
    {
        [$query, $search, $active, $sort, $direction] = $this->filtered($resource, $request);

        // Count first, so a page number beyond the end shows the last page instead of an empty one.
        $perPage = $resource->config->getPerPage();
        $paginator = new OffsetPaginator(fetchJoinCollection: false);
        $total = $paginator->getTotalCount($query);
        $page = min(max(1, $request->query->getInt('page', 1)), max(1, (int) ceil($total / $perPage)));
        $items = $paginator->paginate($query, Window::fromPageNumberAndSize($page, $perPage))->getItems();

        return new ListResult(array_values(array_filter($items, \is_object(...))), $total, $page, $perPage, $sort, $direction, $search, $active);
    }

    /**
     * Every record of the list as the request filters and sorts it, without paging (CSV export).
     *
     * @param int<1, max>                                      $limit
     * @param ?\Closure(\Doctrine\ORM\QueryBuilder, string): void $refine adds conditions (the root alias is passed)
     *
     * @return list<object>
     */
    public function all(AdminResource $resource, Request $request, int $limit, ?\Closure $refine = null): array
    {
        $query = $this->filtered($resource, $request)[0];
        if ($refine !== null) {
            $refine($query, self::ALIAS);
        }
        $records = $query->setMaxResults($limit)->getQuery()->getResult();

        return \is_array($records) ? array_values(array_filter($records, \is_object(...))) : [];
    }

    /**
     * The list query with the request's search, filters and sort applied.
     *
     * @return array{QueryBuilder, string, array<string, mixed>, ?string, string} query, search, active filters, sort, direction
     */
    private function filtered(AdminResource $resource, Request $request): array
    {
        $query = $this->scoped($resource);
        $alias = self::ALIAS;

        // Relations shown in the list are fetched with the rows: one query, not one per row.
        foreach ($resource->fieldsOn(Page::Index) as $field) {
            if ($field->type === FieldType::Relation && !$field->isMultiple()) {
                $join = 'rel_' . $field->name;
                $query->leftJoin($alias . '.' . $field->name, $join)->addSelect($join);
            }
        }

        $search = trim($request->query->getString('q'));
        $this->applySearch($query, $resource, $search);

        $active = [];
        $requested = $request->query->all('filter');
        foreach ($resource->fieldsOn(Page::Filter) as $field) {
            $value = $requested[$field->name] ?? null;
            $rules = $resource->config->getPublishing();
            if ($this->states !== null && $rules?->field === $field->name) {
                $value = \is_string($value) && isset(((array) $field->getChoices())[$value]) ? $value : null; // a place of the workflow
                if ($value !== null) {
                    $this->states->filter($query, $alias, $this->manager($resource)->getClassMetadata($resource->metadata->entity), $rules, $value);
                }
            } else {
                $value = $this->filters->apply($query, $alias, $resource->metadata->entity, $field, $value);
            }
            if ($value !== null) {
                $active[$field->name] = $value;
            }
        }

        $sort = $request->query->getString('sort');
        $sortField = $resource->field($sort);
        $direction = strtolower($request->query->getString('dir')) === 'desc' ? 'DESC' : 'ASC';
        if ($sortField === null || !$sortField->isSortable() || !$sortField->isOn(Page::Index)) {
            $sort = null;
            $direction = $resource->config->sortDirection();
            $default = $resource->config->sortField() ?? $this->identifier($resource);
            $query->orderBy($alias . '.' . $default, self::direction($direction));
        } else {
            $query->orderBy($alias . '.' . $sort, self::direction($direction));
        }

        return [$query, $search, $active, $sort, $direction];
    }

    /**
     * Records matching a search, within the admin's scope, in its default order (autocomplete).
     *
     * @param int<1, max> $limit
     *
     * @return list<object>
     */
    public function search(AdminResource $resource, string $search, int $limit): array
    {
        $query = $this->scoped($resource);
        $this->applySearch($query, $resource, $search);
        $query->orderBy(self::ALIAS . '.' . ($resource->config->sortField() ?? $this->identifier($resource)), self::direction($resource->config->sortDirection()))->setMaxResults($limit);
        $records = $query->getQuery()->getResult();

        return \is_array($records) ? array_values(array_filter($records, \is_object(...))) : [];
    }

    /** The record with this identifier, if the admin's scope allows it. */
    public function find(AdminResource $resource, string $id): ?object
    {
        $identifier = $this->identifier($resource);
        // Bound with the column's Doctrine type, so ids stored differently from their URL form (ULID or UUID in
        // binary) match; an id that cannot be converted matches nothing.
        $type = $this->manager($resource)->getClassMetadata($resource->metadata->entity)->getTypeOfField($identifier);
        if (!ColumnValue::fits($id, $type)) {
            return null;
        }
        try {
            $record = $this->scoped($resource)
                ->andWhere(\sprintf('%s.%s = :id', self::ALIAS, $identifier))
                ->setParameter('id', $id, $type)
                ->getQuery()
                ->getOneOrNullResult();
        } catch (ConversionException|\InvalidArgumentException) {
            return null;
        }

        return \is_object($record) ? $record : null;
    }

    /**
     * Records of an admin for a select (relation filters), within its scope.
     *
     * @return list<object>
     */
    public function options(AdminResource $resource, int $limit): array
    {
        $records = $this->scoped($resource)->setMaxResults($limit)->getQuery()->getResult();

        return \is_array($records) ? array_values(array_filter($records, \is_object(...))) : [];
    }

    /**
     * Records of an entity that has no admin, for a select.
     *
     * @param class-string $class
     *
     * @return list<object>
     */
    public function optionsOf(string $class, int $limit): array
    {
        return $this->doctrine->getRepository($class)->findBy([], null, $limit);
    }

    /** How many records in the admin's scope have this value. */
    public function countWhere(AdminResource $resource, string $property, mixed $value): int
    {
        $count = $this->scoped($resource)->select(\sprintf('COUNT(%s)', self::ALIAS))
            ->andWhere(\sprintf('%s.%s = :value', self::ALIAS, $property))->setParameter('value', $value)
            ->getQuery()->getSingleScalarResult();

        return is_numeric($count) ? (int) $count : 0;
    }

    public function identifierValue(AdminResource $resource, object $entity): string
    {
        return $this->identifierOf($entity, $resource->metadata->entity);
    }

    /**
     * Identifier of any record, as text.
     *
     * @param class-string|null $class
     */
    public function identifierOf(object $entity, ?string $class = null): string
    {
        $class ??= $entity::class;
        $values = $this->doctrine->getManagerForClass($class)?->getClassMetadata($class)->getIdentifierValues($entity) ?? [];
        $value = reset($values);

        return \is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';
    }

    public function manager(AdminResource $resource): EntityManagerInterface
    {
        $manager = $this->doctrine->getManagerForClass($resource->metadata->entity);
        if (!$manager instanceof EntityManagerInterface) {
            throw new \LogicException(\sprintf('"%s" is not managed by Doctrine ORM.', $resource->metadata->entity));
        }

        return $manager;
    }

    /** Doctrine 3.8+ takes the PHP 8.6 SortDirection enum (polyfilled by symfony/polyfill-php86). */
    private static function direction(string $direction): \SortDirection
    {
        return $direction === 'DESC' ? \SortDirection::Descending : \SortDirection::Ascending;
    }

    /** One searchable field contains the text (see TextSearch), in the column or a translation. No condition when the text is empty. */
    private function applySearch(QueryBuilder $query, AdminResource $resource, string $search): void
    {
        $fields = array_filter($resource->fields, static fn (Field $field): bool => $field->isSearchable());
        if ($fields === [] || !TextSearch::bind($query, 'search', $search)) {
            return;
        }
        $conditions = [];
        foreach ($fields as $field) {
            $conditions[] = TextSearch::contains($query, self::ALIAS . '.' . $field->name, 'search');
            $conditions[] = $this->translations->searchCondition($query, self::ALIAS, $resource->metadata->entity, $field->name, 'search');
        }
        $query->andWhere(implode(' OR ', array_filter($conditions, \is_string(...))));
    }

    private function scoped(AdminResource $resource): QueryBuilder
    {
        $query = $this->manager($resource)->createQueryBuilder()->select(self::ALIAS)->from($resource->metadata->entity, self::ALIAS);
        $resource->admin->query($query, self::ALIAS);

        return $query;
    }

    private function identifier(AdminResource $resource): string
    {
        return $this->manager($resource)->getClassMetadata($resource->metadata->entity)->getSingleIdentifierFieldName();
    }
}
