---
title: Installation
summary: Install the bundle, import its routes, protect the admin prefix and open the dashboard, in five minutes.
applies_to: 0.1
related: [how-to/add-menu-items.md, reference/configuration.md, reference/routes.md]
---

# Installation

**Result:** an admin dashboard at `/admin`, with a sidebar, dark mode and a language menu, behind your login.

## Requirements

- PHP 8.5, Symfony 8.1 with `symfony/asset-mapper` (the default for new Symfony apps).
- A firewall that logs your admins in (form login, HTTP basic…). The bundle does not create users or login pages.

## 1. Install

```bash
composer require ajroudsoftwares/admin-bundle
```

Register it in `config/bundles.php` (Symfony Flex does not do it for this bundle):

```php
AjroudSoftwares\AdminBundle\AjroudAdminBundle::class => ['all' => true],
```

## 2. Configure

<!-- example: config/packages/ajroud_admin.yaml -->
```yaml
# config/packages/ajroud_admin.yaml
ajroud_admin:
    title: Acme
    role: ROLE_ADMIN
    locales: [en, fr, ar]   # first = default; ar switches the layout to right-to-left
    theme:
        primary: '#3b7540'
```

Every key is optional; see the [configuration reference](../reference/configuration.md).

## 3. Import the routes

<!-- example: config/routes/ajroud_admin.yaml -->
```yaml
# config/routes/ajroud_admin.yaml
ajroud_admin:
    resource: .
    type: ajroud_admin
    prefix: /admin
```

## 4. Protect the prefix

<!-- example: config/packages/security.yaml -->
```yaml
# config/packages/security.yaml (excerpt): protect the admin prefix with your firewall.
security:
    access_control:
        - { path: ^/admin, roles: ROLE_ADMIN }
```

The bundle also checks `ajroud_admin.role` on each of its pages (or the admin's own `role`), so a missing rule never exposes the admin. A user who lacks `ajroud_admin.role` but may open some admins (their own `role`) is sent from the dashboard to the first of them.

## 5. Open it

Log in, then go to `/admin/`. CSS and JavaScript are served by AssetMapper from the bundle: no `importmap:require`, no Node, no build step.

## Common mistakes

- **`There is no extension able to load the configuration for "ajroud_admin"`:** the bundle is not in `config/bundles.php`.
- **404 on `/admin/`:** the route import is missing or uses another prefix. Check with `bin/console debug:router ajroud_admin_dashboard`.
- **Unstyled page in production:** run `bin/console asset-map:compile` during your deploy, as for your own assets.
- **Redirect loop to the login page:** the user lacks the role set in `ajroud_admin.role`.

## Next

- [Add your pages to the menu](../how-to/add-menu-items.md)
- [Override a template](../how-to/override-templates.md)
- [Change colors and spacing](../how-to/customize-theme.md)
