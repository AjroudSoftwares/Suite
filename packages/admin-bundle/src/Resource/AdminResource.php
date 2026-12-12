<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Resource;

use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Field\Page;

/**
 * An admin ready to serve a request: its metadata, its admin object, its locked fields and settings.
 * Templates receive it as `resource`.
 */
final readonly class AdminResource
{
    /**
     * @param list<Field>                   $fields
     * @param array<string, AdminExtension> $extensions by service id
     */
    public function __construct(
        public ResourceMetadata $metadata,
        public Admin $admin,
        public array $fields,
        public AdminConfig $config,
        public array $extensions = [],
    ) {
    }

    /** The object whose method runs an action: the admin, or the extension that declared it. */
    public function actionTarget(ActionMetadata $action): Admin|AdminExtension
    {
        if ($action->extension === null) {
            return $this->admin;
        }

        return $this->extensions[$action->extension] ?? throw new \LogicException(\sprintf('Admin extension "%s" is not loaded for admin "%s".', $action->extension, $this->name()));
    }

    public function name(): string
    {
        return $this->metadata->name;
    }

    /** @return list<Field> */
    public function fieldsOn(Page $page): array
    {
        return array_values(array_filter($this->fields, static fn (Field $field): bool => $field->isOn($page)));
    }

    /** @return list<Field> fields of the list page (templates: resource.indexFields) */
    public function indexFields(): array
    {
        return $this->fieldsOn(Page::Index);
    }

    /** @return list<Field> */
    public function detailFields(): array
    {
        return $this->fieldsOn(Page::Detail);
    }

    /** @return list<Field> */
    public function formFields(): array
    {
        return $this->fieldsOn(Page::Form);
    }

    /** @return list<Field> */
    public function filterFields(): array
    {
        return $this->fieldsOn(Page::Filter);
    }

    public function field(string $name): ?Field
    {
        return array_find($this->fields, static fn (Field $field): bool => $field->name === $name);
    }

    public function isEnabled(Action $action): bool
    {
        return $this->config->isEnabled($action);
    }
}
