<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Menu;

/**
 * A MenuItem resolved for the current request: URL generated, access checked, active state known.
 * This is what the sidebar template receives.
 *
 * @internal
 */
final readonly class MenuEntry
{
    /**
     * @param list<MenuEntry> $children
     */
    public function __construct(
        public string $label,
        public string $translationDomain,
        public ?string $href,
        public ?string $icon,
        public bool $active,
        public bool $external,
        public array $children = [],
    ) {
    }

    public function isSection(): bool
    {
        return $this->href === null;
    }
}
