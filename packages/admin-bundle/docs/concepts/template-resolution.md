---
title: Template resolution
summary: The order in which the bundle looks for page and field templates (field option, admin, app, bundle) and how to see which one won.
applies_to: 0.1
related: [how-to/override-templates.md, reference/twig-blocks.md, reference/twig-functions.md, reference/console-commands.md]
---

# Template resolution

Every template the bundle renders goes through `TemplateResolver` (Twig: `admin_template()`, `admin_field_template()`). The first existing candidate wins. `<dir>` is `ajroud_admin.templates_dir` (default `admin`), `<admin>` the admin's name.

## Pages and partials

Example: the list page (`crud/index.html.twig`) of the `article` admin.

| Order | Location | Example |
|---|---|---|
| 1 | The admin's folder | `templates/admin/article/crud/index.html.twig` |
| 2 | The app | `templates/admin/crud/index.html.twig` |
| 3 | The bundle | `@AjroudAdmin/crud/index.html.twig` |

The layout (and `_modal.html.twig`, the layout of pages shown in a dialog), `_sidebar`, `_topbar`, `_menu_link`, `dashboard` and the CRUD partials (`crud/_filters`, `crud/_pagination`…) resolve the same way; outside an admin's pages, level 1 is skipped.

## Field display (list and detail pages)

Example: the `status` field (type `choice`) of the `article` admin.

| Order | Location | Example |
|---|---|---|
| 1 | `->template()` on the field | `->template('admin/_status_badge.html.twig')` |
| 2 | The admin's folder, by field name | `templates/admin/article/field/status.html.twig` |
| 3 | The app, by type | `templates/admin/field/choice.html.twig` |
| 4 | The bundle, by type | `@AjroudAdmin/field/choice.html.twig` |

A field template receives `field`, `value`, `entity`, `resource` and `page` (`index` or `detail`). Call the field's getters explicitly (`field.isSortable()`, `field.getChoices()`): Twig would resolve `field.sortable` to the configuration method `sortable()`.

## Why not Symfony's bundle override?

Symfony lets you replace a bundle template with `templates/bundles/AjroudAdminBundle/<name>`. That replaces the file globally and your file cannot extend the original. With the resolver, your file extends `@AjroudAdmin/<name>` and overrides one block, so bundle updates still reach the rest of the page; and you can override one admin or one field only.

## The `templates_dir` setting

Defaults to `admin`. Change it when that folder is taken, for example by another admin you are migrating from:

```yaml
ajroud_admin:
    templates_dir: backoffice
```

## Which template won?

`bin/console admin:debug <admin>` lists the candidates of every page and field, in order ([console commands](../reference/console-commands.md)).
