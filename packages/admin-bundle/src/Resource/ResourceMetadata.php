<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Resource;

use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Config\ActionScope;

/**
 * What #[AsAdmin] says about an admin, resolved when the container is compiled (stored as plain arrays in the
 * container, rebuilt here at runtime without reflection).
 */
final readonly class ResourceMetadata
{
    /**
     * @param class-string $entity
     */
    public function __construct(
        public string $name,
        public string $entity,
        public string $label,
        public string $singular,
        public ?string $icon,
        public ?string $group,
        public ?string $role,
        public int $order,
        public string $serviceId,
        /** @var list<ActionMetadata> */
        public array $actions = [],
        /** @var list<string> service ids of its extensions (#[AsAdminExtension]), in the order they run */
        public array $extensions = [],
        /** Whether it has a menu entry (#[AsAdmin(menu: false)]: reached from another admin only) */
        public bool $menu = true,
    ) {
    }

    public function action(string $name): ?ActionMetadata
    {
        return array_find($this->actions, static fn (ActionMetadata $action): bool => $action->name === $name);
    }

    /** @return list<ActionMetadata> */
    public function actionsIn(ActionScope $scope): array
    {
        return array_values(array_filter($this->actions, static fn (ActionMetadata $action): bool => $action->scope === $scope));
    }

    /** "ajroud_admin_feed_category_edit" for name "feed-category" and Action::Edit. */
    public function routeName(Action $action): string
    {
        return $this->routePrefix() . $action->value;
    }

    public function routePrefix(): string
    {
        return 'ajroud_admin_' . str_replace('-', '_', $this->name) . '_';
    }

    /** Security attribute checked for an action: "ADMIN_FEED_CATEGORY_EDIT". */
    public function attribute(Action $action): string
    {
        return strtoupper('admin_' . str_replace('-', '_', $this->name) . '_' . $action->value);
    }

    /** Security attribute checked for its custom actions, except the read-only ones: "ADMIN_FEED_CATEGORY_RUN". */
    public function runAttribute(): string
    {
        return strtoupper('admin_' . str_replace('-', '_', $this->name) . '_run');
    }

    /** Security attribute checked to put its records online or take them off: "ADMIN_FEED_CATEGORY_PUBLISH". */
    public function publishAttribute(): string
    {
        return strtoupper('admin_' . str_replace('-', '_', $this->name) . '_publish');
    }

    /**
     * @param array{name: string, entity: class-string, label: string, singular: string, icon: ?string, group: ?string, role: ?string, order: int, menu?: bool, serviceId: string, extensions?: list<string>, actions: list<array{name: string, method: string, scope: string, label: string, icon: ?string, confirm: bool, role: ?string, style: string, extension?: ?string, readOnly?: bool, domain?: string}>} $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            $data['name'],
            $data['entity'],
            $data['label'],
            $data['singular'],
            $data['icon'],
            $data['group'],
            $data['role'],
            $data['order'],
            $data['serviceId'],
            array_map(ActionMetadata::fromArray(...), $data['actions']),
            $data['extensions'] ?? [],
            $data['menu'] ?? true,
        );
    }
}
