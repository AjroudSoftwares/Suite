<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Menu;

/**
 * One sidebar entry, as declared by the bundle or the app (see docs/how-to/add-menu-items.md).
 * Immutable: the with*() methods return a modified copy.
 */
final readonly class MenuItem
{
    /**
     * @param array<string, scalar> $routeParameters
     * @param list<MenuItem>        $children
     */
    private function __construct(
        public string $label,
        public ?string $route = null,
        public array $routeParameters = [],
        public ?string $url = null,
        public ?string $icon = null,
        public array $children = [],
        public ?string $role = null,
        public string $translationDomain = 'messages',
        public ?string $activeRoutePrefix = null,
    ) {
    }

    /**
     * A link to a route of the app or the bundle.
     *
     * @param array<string, scalar> $parameters
     */
    public static function route(string $label, string $route, array $parameters = [], ?string $icon = null): self
    {
        return new self($label, route: $route, routeParameters: $parameters, icon: $icon);
    }

    /** A link to any URL. Absolute URLs open in a new tab. */
    public static function url(string $label, string $url, ?string $icon = null): self
    {
        return new self($label, url: $url, icon: $icon);
    }

    /**
     * A titled group of links. Hidden when none of its children is visible to the user.
     *
     * @param list<MenuItem> $children
     */
    public static function section(string $label, array $children, ?string $icon = null): self
    {
        return new self($label, icon: $icon, children: $children);
    }

    /** Only users with this role (or security attribute) see the item. */
    public function withRole(string $role): self
    {
        return $this->copy(['role' => $role]);
    }

    /** Translation domain of the label (default "messages"). */
    public function withTranslationDomain(string $domain): self
    {
        return $this->copy(['translationDomain' => $domain]);
    }

    /** Also marks the entry active on every route whose name starts with this prefix (for example all pages of an admin). */
    public function withActiveRoutes(string $routePrefix): self
    {
        return $this->copy(['activeRoutePrefix' => $routePrefix]);
    }

    /** A copy of this section with one more entry at the end. */
    public function withChild(MenuItem $child): self
    {
        return new self($this->label, $this->route, $this->routeParameters, $this->url, $this->icon, [...$this->children, $child], $this->role, $this->translationDomain, $this->activeRoutePrefix);
    }

    public function isSection(): bool
    {
        return $this->route === null && $this->url === null;
    }

    /** @param array{role?: string, translationDomain?: string, activeRoutePrefix?: string} $changes */
    private function copy(array $changes): self
    {
        return new self(
            $this->label,
            $this->route,
            $this->routeParameters,
            $this->url,
            $this->icon,
            $this->children,
            $changes['role'] ?? $this->role,
            $changes['translationDomain'] ?? $this->translationDomain,
            $changes['activeRoutePrefix'] ?? $this->activeRoutePrefix,
        );
    }
}
