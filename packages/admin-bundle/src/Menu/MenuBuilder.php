<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Menu;

use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Config\AdminSettings;
use AjroudSoftwares\AdminBundle\Event\BuildMenuEvent;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Routing\AdminRouteLoader;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Builds the sidebar: bundle entries + BuildMenuEvent listeners, then resolves URLs, roles and the active entry.
 * The result is computed once per request (reset() clears it between requests on long-running servers).
 *
 * @internal
 */
final class MenuBuilder implements ResetInterface
{
    /** @var list<MenuEntry>|null */
    private ?array $entries = null;

    public function __construct(
        private readonly EventDispatcherInterface $dispatcher,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly RequestStack $requestStack,
        private readonly ResourceRegistry $registry,
        private readonly AdminSettings $settings,
    ) {
    }

    /** @return list<MenuEntry> */
    public function build(): array
    {
        if ($this->entries !== null) {
            return $this->entries;
        }
        $event = new BuildMenuEvent([
            MenuItem::route('menu.dashboard', AdminRouteLoader::DASHBOARD, icon: 'bi:speedometer2')->withTranslationDomain('AjroudAdmin')->withRole($this->settings->role),
            ...$this->adminItems(),
        ]);
        $this->dispatcher->dispatch($event);

        return $this->entries = $this->resolveAll($event->items());
    }

    /**
     * One entry per admin, in #[AsAdmin] order; admins with a group go into a section named after it.
     *
     * @return list<MenuItem>
     */
    private function adminItems(): array
    {
        $items = [];
        $groups = [];
        foreach ($this->registry->all() as $metadata) {
            if (!$metadata->menu) {
                continue;
            }
            $item = MenuItem::route($metadata->label, $metadata->routeName(Action::Index), icon: $metadata->icon)
                ->withRole($metadata->attribute(Action::Index))
                ->withActiveRoutes($metadata->routePrefix());
            if ($metadata->group === null) {
                $items[] = $item;
            } else {
                $groups[$metadata->group][] = $item;
            }
        }
        foreach ($groups as $label => $children) {
            $items[] = MenuItem::section((string) $label, $children);
        }

        return $items;
    }

    /** The first page of the menu the user may open (sections included), external links excepted. */
    public function firstLink(): ?string
    {
        $entries = $this->build();
        while ($entries !== []) {
            $entry = array_shift($entries);
            if ($entry->isSection()) {
                array_unshift($entries, ...$entry->children);
            } elseif (!$entry->external) {
                return $entry->href;
            }
        }

        return null;
    }

    public function reset(): void
    {
        $this->entries = null;
    }

    /**
     * @param list<MenuItem> $items
     *
     * @return list<MenuEntry>
     */
    private function resolveAll(array $items): array
    {
        $entries = [];
        foreach ($items as $item) {
            $entry = $this->resolve($item);
            if ($entry !== null) {
                $entries[] = $entry;
            }
        }

        return $entries;
    }

    private function resolve(MenuItem $item): ?MenuEntry
    {
        if ($item->role !== null && !$this->authorization->isGranted($item->role)) {
            return null;
        }
        if ($item->isSection()) {
            $children = $this->resolveAll($item->children);
            if ($children === []) {
                return null;
            }
            $active = array_any($children, static fn (MenuEntry $child): bool => $child->active);

            return new MenuEntry($item->label, $item->translationDomain, null, $item->icon, $active, false, $children);
        }
        if ($item->route !== null) {
            $href = $this->urlGenerator->generate($item->route, $item->routeParameters);
            $current = $this->requestStack->getCurrentRequest()?->attributes->get('_route');
            $active = \is_string($current) && ($current === $item->route || ($item->activeRoutePrefix !== null && str_starts_with($current, $item->activeRoutePrefix)));

            return new MenuEntry($item->label, $item->translationDomain, $href, $item->icon, $active, false);
        }
        $href = (string) $item->url;

        return new MenuEntry($item->label, $item->translationDomain, $href, $item->icon, false, (bool) preg_match('#^https?://#', $href));
    }
}
