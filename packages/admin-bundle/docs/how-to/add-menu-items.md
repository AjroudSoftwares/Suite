---
title: Add menu items
summary: Add links, sections or entries inside an admin group to the sidebar with a BuildMenuEvent listener, optionally restricted to a role.
applies_to: 0.1
related: [reference/php-api.md, reference/twig-functions.md, how-to/override-templates.md]
---

# Add menu items

**Result:** your own entries in the sidebar, next to the dashboard and the admins' entries (each admin adds itself, in its `group` section).

## Steps

Create a listener for `BuildMenuEvent`. It runs once per request, when the sidebar is built.

<!-- example: src/EventListener/AdminMenuListener.php -->
```php
<?php

declare(strict_types=1);

namespace App\EventListener;

use AjroudSoftwares\AdminBundle\Event\BuildMenuEvent;
use AjroudSoftwares\AdminBundle\Menu\MenuItem;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final class AdminMenuListener
{
    public function __invoke(BuildMenuEvent $event): void
    {
        // Your own page, in the section of an admin group (#[AsAdmin(group: 'Content')]).
        $event->addToSection('Content', MenuItem::route('Statistics', 'app_admin_statistics', icon: 'bi:graph-up')->withRole('ROLE_ADMIN'));

        // A new titled section; it disappears when the user can see none of its links.
        $event->add(MenuItem::section('Links', [
            MenuItem::url('Website', 'https://example.com', icon: 'bi:globe'),
        ]));

        // Shown only to users with this role.
        $event->add(MenuItem::route('Settings', 'app_admin_settings', icon: 'bi:gear')->withRole('ROLE_SUPER_ADMIN'));
    }
}
```

That's all: with autoconfiguration, the attribute registers the listener.

## Options

| Need | Use |
|---|---|
| Link to a route | `MenuItem::route('Label', 'route_name', ['param' => 1], icon: 'bi:name')` |
| Link to a URL | `MenuItem::url('Label', '/path')`. Absolute URLs (`https://…`) open in a new tab, with an icon |
| Group links under a title | `MenuItem::section('Title', [ …items ])` (one level deep) |
| Add to an existing section | `$event->addToSection('Content', $item)`: the section of an admin group, created when missing |
| Keep an entry active on sub-pages | `->withActiveRoutes('app_report_')`: active on every route starting with the prefix |
| Restrict to a role | `->withRole('ROLE_X')` on any item or section |
| Translate the label | Labels are translation keys, domain `messages` by default; `->withTranslationDomain('admin')` to change it |
| Remove an entry | `$event->remove('Label')` |

## Icons

`icon: 'bi:name'` renders `assets/icons/bi/name.svg` from your app, the layout used by Symfony UX Icons. Get one with `bin/console ux:icons:import bi:name` (no need to install the UX Icons bundle for the admin). A missing icon renders nothing; the label is always shown.

## Rules

- The active entry is the one whose route is the current route (or matches its `withActiveRoutes()` prefix; admin entries stay active on all five pages). URL entries are never marked active.
- A section with no visible child is not rendered.

## Common mistakes

- **"Route does not exist" when rendering the sidebar:** the route name in `MenuItem::route()` is wrong. Check it with `bin/console debug:router`.
- **Label shown as a key (`menu.articles`):** add the key to `translations/messages.<locale>.yaml`, or set the right domain.
