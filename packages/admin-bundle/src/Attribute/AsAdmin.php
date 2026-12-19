<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Attribute;

/**
 * Turns a class extending Admin into an admin resource: list, create, edit, detail and delete pages for one entity.
 * Read when the container is compiled, never at runtime. See docs/how-to/create-an-admin.md.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class AsAdmin
{
    /**
     * @param class-string $entity   the Doctrine entity the admin manages
     * @param string|null  $name     URL segment and route name part (default: entity short name in kebab case, "feed-category")
     * @param string|null  $label    title of the list page and the menu entry, plain text or a translation key (default: humanized name)
     * @param string|null  $singular name of one record, used in "Add …" (default: same as the label)
     * @param string|null  $icon     menu icon, "prefix:name" (default: none)
     * @param string|null  $group    menu section the entry goes into, plain text or a translation key (default: no section)
     * @param string|null  $role     role or security attribute required for every page of this admin (default: ajroud_admin.role)
     * @param int          $order    position in the menu, lower first, then by label
     * @param bool         $menu     false: no menu entry (an admin reached from its parent, e.g. through a children field)
     */
    public function __construct(
        public string $entity,
        public ?string $name = null,
        public ?string $label = null,
        public ?string $singular = null,
        public ?string $icon = null,
        public ?string $group = null,
        public ?string $role = null,
        public int $order = 0,
        public bool $menu = true,
    ) {
    }
}
