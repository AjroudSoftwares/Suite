<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Twig;

use AjroudSoftwares\AdminBundle\Import\ProfileStore;
use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Config\ActionScope;
use AjroudSoftwares\AdminBundle\Controller\ActionController;
use AjroudSoftwares\AdminBundle\Controller\CrudController;
use AjroudSoftwares\AdminBundle\Resource\ActionMetadata;
use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Field\FieldType;
use AjroudSoftwares\AdminBundle\Form\TranslationFields;
use AjroudSoftwares\AdminBundle\Form\UploadFields;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Twig functions of the CRUD pages. Documented in docs/reference/twig-functions.md (a test enforces it).
 *
 * @internal
 */
final class CrudExtension extends AbstractExtension
{
    public function __construct(
        private readonly ResourceRegistry $registry,
        private readonly ListQuery $lists,
        private readonly TemplateResolver $templates,
        private readonly LabelTranslator $labels,
        private readonly ValueFormatter $formatter,
        private readonly PropertyAccessorInterface $properties,
        private readonly UrlGeneratorInterface $urls,
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly CsrfTokenManagerInterface $csrf,
        private readonly TranslationFields $translations,
        private readonly UploadFields $uploads,
        private readonly ProfileStore $profiles,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('admin_path', $this->path(...)),
            new TwigFunction('admin_can', $this->can(...)),
            new TwigFunction('admin_resource_label', $this->resourceLabel(...)),
            new TwigFunction('admin_field_label', $this->labels->field(...)),
            new TwigFunction('admin_field_template', $this->fieldTemplate(...)),
            new TwigFunction('admin_value', $this->value(...)),
            new TwigFunction('admin_record', $this->formatter->record(...)),
            new TwigFunction('admin_id', $this->id(...)),
            new TwigFunction('admin_format_date', $this->formatter->date(...)),
            new TwigFunction('admin_format_number', $this->formatter->number(...)),
            new TwigFunction('admin_choice_label', $this->choiceLabel(...)),
            new TwigFunction('admin_relation_options', $this->relationOptions(...)),
            new TwigFunction('admin_delete_token', $this->deleteToken(...)),
            new TwigFunction('admin_resource_for', $this->resourceFor(...)),
            new TwigFunction('admin_content_locales', $this->contentLocales(...)),
            new TwigFunction('admin_upload_url', $this->uploads->url(...)),
            new TwigFunction('admin_money', $this->money(...)),
            new TwigFunction('admin_format_percent', $this->formatter->percent(...)),
            new TwigFunction('admin_money_value', $this->formatter->money(...)),
            new TwigFunction('admin_children', $this->children(...)),
            new TwigFunction('admin_actions', $this->actions(...)),
            new TwigFunction('admin_action_path', $this->actionPath(...)),
            new TwigFunction('admin_action_token', $this->actionToken(...)),
            new TwigFunction('admin_export_path', $this->exportPath(...)),
            new TwigFunction('admin_export_profiles', $this->exportProfiles(...)),
            new TwigFunction('admin_custom_export_path', $this->customExportPath(...)),
            new TwigFunction('admin_inline_path', $this->inlinePath(...)),
        ];
    }

    /** A money field's value with its currency (fixed, or read from the record's currency property). */
    public function money(object $entity, Field $field, mixed $value): string
    {
        $currency = $field->getCurrency();
        $property = $field->getCurrencyField();
        if ($property !== null && $this->properties->isReadable($entity, $property)) {
            $read = $this->properties->getValue($entity, $property);
            $currency = \is_string($read) && $read !== '' ? strtoupper($read) : $currency;
        }

        return $this->formatter->money(\is_int($value) || \is_float($value) || \is_string($value) ? $value : null, $currency);
    }

    /**
     * What a children field shows: the child admin (null when the child entity has none or the user may not see it),
     * the back-reference property, and the child records within that admin's scope.
     *
     * @return array{resource: ?AdminResource, mappedBy: string, records: list<object>}
     */
    public function children(object $entity, Field $field): array
    {
        $target = $field->getTargetEntity();
        $metadata = $target !== null ? $this->registry->forEntity($target) : null;
        $owner = $this->registry->forEntity($entity);
        $ownerMetadata = $owner !== null ? $this->registry->classMetadata($owner->entity) : null;
        $mappedBy = $ownerMetadata !== null && $ownerMetadata->hasAssociation($field->name) && $ownerMetadata->isAssociationInverseSide($field->name)
            ? $ownerMetadata->getAssociationMappedByTargetField($field->name)
            : '';
        $value = $this->value($entity, $field);
        $records = is_iterable($value) ? array_values(array_filter([...$value], \is_object(...))) : [];
        if ($metadata === null || !$this->can($metadata->name, Action::Index->value)) {
            return ['resource' => null, 'mappedBy' => $mappedBy, 'records' => $records];
        }
        $child = $this->registry->get($metadata->name);
        // Only the children the child admin's scope allows.
        $records = array_values(array_filter($records, fn (object $record): bool => $this->lists->find($child, $this->lists->identifierValue($child, $record)) !== null));

        return ['resource' => $child, 'mappedBy' => $mappedBy, 'records' => $records];
    }

    /**
     * Custom actions of a scope ("row", "batch", "page") the user may run; batch also lists the built-in
     * "delete selected" when deleting is allowed.
     *
     * @return list<ActionMetadata>
     */
    public function actions(AdminResource $resource, string $scope): array
    {
        $scope = ActionScope::from($scope);
        $actions = array_values(array_filter(
            $resource->metadata->actionsIn($scope),
            fn (ActionMetadata $action): bool => ($action->readOnly || $this->authorization->isGranted($resource->metadata->runAttribute()))
                && ($action->role === null || $this->authorization->isGranted($action->role)),
        ));
        if ($scope === ActionScope::Batch && $this->can($resource, Action::Delete->value)) {
            $actions[] = ActionController::deleteSelectedAction();
        }

        return $actions;
    }

    /** URL running (or confirming) an action; $entity for row actions, $back the page to return to. */
    public function actionPath(AdminResource $resource, ActionMetadata $action, ?object $entity = null, ?string $back = null): string
    {
        $parameters = ['action' => $action->name] + ($entity !== null ? ['id' => $this->id($entity)] : []) + ($back !== null ? ['back' => $back] : []);

        return $this->urls->generate($resource->metadata->routePrefix() . 'action', $parameters);
    }

    public function actionToken(AdminResource $resource, ActionMetadata $action): string
    {
        return $this->csrf->getToken(ActionController::tokenId($resource, $action))->getValue();
    }

    /**
     * URL of the CSV export of the list, with its search, filters and sort.
     *
     * @param array<string, mixed> $query
     */
    public function exportPath(AdminResource $resource, array $query = []): string
    {
        return $this->urls->generate($resource->metadata->routePrefix() . 'export', array_diff_key($query, ['page' => true]));
    }

    /** @return list<string> names of the saved export profiles of an admin */
    public function exportProfiles(AdminResource $resource): array
    {
        return $this->profiles->names($resource->name(), ProfileStore::EXPORT);
    }

    /**
     * URL of the export page with the list's search, filters and sort; with a profile and $download, of the file.
     *
     * @param array<string, mixed> $query
     */
    public function customExportPath(AdminResource $resource, array $query = [], ?string $profile = null, bool $download = false, ?string $format = null): string
    {
        $parameters = ['list' => http_build_query(array_diff_key($query, ['page' => true]))];
        if ($profile !== null) {
            $parameters += ['profile' => $profile] + ($download ? ['download' => 1] : []);
        }
        if ($format !== null) {
            $parameters += ['format' => $format] + ($download ? ['download' => 1] : []);
        }

        return $this->urls->generate($resource->metadata->routePrefix() . 'export_custom', array_filter($parameters, static fn (mixed $value): bool => $value !== ''));
    }

    /** URL of the one-field form editing $field of $entity from the list (fields with editableInList()). */
    public function inlinePath(AdminResource $resource, object $entity, Field $field): string
    {
        return $this->urls->generate($resource->metadata->routePrefix() . 'field', ['id' => $this->id($entity), 'field' => $field->name]);
    }

    /**
     * Content locales, the default one (the entity's own columns) first.
     *
     * @return list<string>
     */
    public function contentLocales(): array
    {
        return [$this->translations->defaultLocale(), ...$this->translations->otherLocales()];
    }

    /** Name of the admin managing this record or class, null when there is none. */
    public function resourceFor(object|string $entity): ?string
    {
        return $this->registry->forEntity($entity)?->name;
    }

    /**
     * URL of an admin page. $entity is required for detail, edit and delete.
     *
     * @param array<string, mixed> $query
     */
    public function path(AdminResource|string $resource, string $action, ?object $entity = null, array $query = []): string
    {
        $resource = \is_string($resource) ? $this->registry->get($resource) : $resource;
        $parameters = $query + ($entity !== null ? ['id' => $this->id($entity)] : []);

        return $this->urls->generate($resource->metadata->routeName(Action::from($action)), $parameters);
    }

    /** Whether the current user may open this page of this admin (role and enabled actions). */
    public function can(AdminResource|string $resource, string $action): bool
    {
        $metadata = \is_string($resource) ? ($this->registry->all()[$resource] ?? null) : $resource->metadata;

        return $metadata !== null && $this->authorization->isGranted($metadata->attribute(Action::from($action)));
    }

    public function resourceLabel(AdminResource $resource, bool $singular = false): string
    {
        return $this->labels->resource($resource->metadata, $singular);
    }

    public function fieldTemplate(AdminResource $resource, Field $field): string
    {
        return $this->templates->resolveField($field, $resource->name());
    }

    /** The field's value on a record (getter, isser or public property); null when it cannot be read. */
    public function value(object $entity, Field $field): mixed
    {
        $value = $this->properties->isReadable($entity, $field->getPath()) ? $this->properties->getValue($entity, $field->getPath()) : null;
        if (\is_string($value) && \in_array($field->type, [FieldType::Date, FieldType::DateTime], true)) {
            try {
                return new \DateTimeImmutable($value); // path() fields keep dates as strings
            } catch (\Exception) {
            }
        }

        return $value;
    }

    public function id(object $entity): string
    {
        $metadata = $this->registry->forEntity($entity);
        if ($metadata === null) {
            $id = method_exists($entity, 'getId') ? $entity->getId() : null;

            return \is_scalar($id) ? (string) $id : '';
        }

        return $this->lists->identifierValue($this->registry->get($metadata->name), $entity);
    }

    /** Label of a choice value: the configured label, the enum's label() method, or the humanized enum case. */
    public function choiceLabel(Field $field, mixed $value): string
    {
        return $this->formatter->choice($field, $value);
    }

    /**
     * Records a relation filter offers (at most 200, in their natural order).
     *
     * @return list<object>
     */
    public function relationOptions(Field $field): array
    {
        $target = $field->getTargetEntity();
        if ($target === null) {
            return [];
        }
        $metadata = $this->registry->forEntity($target);
        if ($metadata !== null && $this->can($metadata->name, Action::Index->value)) {
            return $this->lists->options($this->registry->get($metadata->name), 200);
        }

        return $this->lists->optionsOf($target, 200);
    }

    public function deleteToken(AdminResource $resource, object $entity): string
    {
        return $this->csrf->getToken(CrudController::deleteTokenId($resource, $this->id($entity)))->getValue();
    }
}
