---
title: PHP API
summary: Public PHP classes of the bundle (AsAdmin, Admin, Fields, Field, FieldType, AdminConfig, menu classes, template objects); everything else is internal.
applies_to: 0.1
related: [reference/admin-class.md, reference/field-options.md, how-to/add-menu-items.md, reference/twig-functions.md]
---

# PHP API

Classes listed here follow semantic versioning. Classes marked `@internal` in the code can change in any release: don't use them in your app. A test fails if a class of `src/` is neither listed here nor marked `@internal`.

## Writing admins

| Class | Role | Reference |
|---|---|---|
| `AjroudSoftwares\AdminBundle\Attribute\AsAdmin` | Attribute turning a class into an admin | [Admin class](admin-class.md#asadmin) |
| `AjroudSoftwares\AdminBundle\Resource\Admin` | Base class: `fields()`, `configure()`, `query()`, `createEntity()` | [Admin class](admin-class.md#admin-methods) |
| `AjroudSoftwares\AdminBundle\Attribute\AsAdminExtension` | Attribute turning a class into an extension of an admin you don't own | [Extend an admin](../how-to/extend-an-admin.md) |
| `AjroudSoftwares\AdminBundle\Resource\AdminExtension` | Base class of an extension: `fields()`, `configure()`, plus `#[AsAction]` methods | [Extend an admin](../how-to/extend-an-admin.md) |
| `AjroudSoftwares\AdminBundle\Field\Fields` | The field list passed to `fields()`: `add()`, `get()`, `guess()`, `remove()` and one method per type (`text()`, `relation()`…) | [Field types](field-types.md) |
| `AjroudSoftwares\AdminBundle\Field\Field` | One field and its options | [Field options](field-options.md) |
| `AjroudSoftwares\AdminBundle\Field\FieldType` | Enum of field types | [Field types](field-types.md) |
| `AjroudSoftwares\AdminBundle\Field\Page` | Enum: `Index`, `Detail`, `Form`, `Filter` (`Field::isOn(Page)`) | |
| `AjroudSoftwares\AdminBundle\Config\AdminConfig` | Page settings passed to `configure()` | [Admin class](admin-class.md#adminconfig) |
| `AjroudSoftwares\AdminBundle\Attribute\AsAction` | Attribute turning an admin method into a button | [Add actions](../how-to/add-actions.md) |
| `AjroudSoftwares\AdminBundle\Config\ActionScope` | Enum: `Row`, `Batch`, `Page` (where an action appears) | [Add actions](../how-to/add-actions.md) |
| `AjroudSoftwares\AdminBundle\Action\ActionResult` | What an action returns: `success()`, `error()`, `redirect()`, `response()` | [Add actions](../how-to/add-actions.md) |
| `AjroudSoftwares\AdminBundle\Config\Action` | Enum of pages: `Index`, `New`, `Edit`, `Detail`, `Delete`, and `Autocomplete` (the JSON search of relation fields, allowed with the list) | |

## Forms and translations

| Class | Role |
|---|---|
| `AjroudSoftwares\AdminBundle\Form\RichTextType` | Tiptap editor, HTML cleaned by the `ajroud_admin.rich_text` sanitizer; usable in your own forms (theme `@AjroudAdmin/form/theme.html.twig`) |
| `AjroudSoftwares\AdminBundle\Form\ListType` | A list of strings edited one per line; usable in your own forms |
| `AjroudSoftwares\AdminBundle\Upload\FileStorage` | Interface of the file storage used by image fields: `store()`, `delete()`, `url()`. Alias it to your service ([upload images](../how-to/upload-images.md)) |
| `AjroudSoftwares\AdminBundle\Translation\TranslatableAdapter` | Interface reading and writing translations: `translatableFields()`, `defaultLocale()`, `useDefaultLocale()`, `load()`, `save()`, `searchCondition()` (a DQL condition for the list search, or `null`). Alias it to your implementation for a translation system other than Gedmo ([translate fields](../how-to/translate-fields.md)) |

## Import and export

| Class | Role |
|---|---|
| `AjroudSoftwares\AdminBundle\Import\ProfileStore` | Interface of saved import and export profiles, per admin, kind (`ProfileStore::IMPORT`, `ProfileStore::EXPORT`) and name: `names()`, `load()`, `save()`, `delete()`. Alias it to keep profiles in your database ([import CSV files](../how-to/import-csv.md)) |
| `AjroudSoftwares\AdminBundle\Export\ProfileExporter` | `export(admin, settings, listQuery = [], refine = null)`: the file of an export profile (columns, related fields, format, period), for your commands and jobs; `refine` adds query conditions (`fn (QueryBuilder $qb, string $alias)`, e.g. records changed since the last run) ([export profiles](../how-to/export-profiles.md)) |
| `AjroudSoftwares\AdminBundle\Export\ExportFile` | What `export()` returns: `content`, `filename`, `mimeType`, `rows`; `response()` for a download |
| `AjroudSoftwares\AdminBundle\Import\ImportHistory` | Interface of the import history used by undo: `record()`, `latest()`, `get()`. Alias it like the profile store |
| `AjroudSoftwares\AdminBundle\Import\ImportRun` | One recorded import: `id`, `admin`, `file`, `profile`, `user`, `at`, `counts`, `changes`, `undoneAt`; `undone()`, `canUndo()`, `toArray()`, `fromArray()`; templates receive a list as `runs` |
| `AjroudSoftwares\AdminBundle\Export\XlsxWriter` | `write(rows, header = false, dateFormat = 'yyyy-mm-dd', sheet = 'Sheet1')`: an Excel workbook (`.xlsx`, one sheet) as bytes; cells keep their type (numbers, booleans, `\DateTimeInterface` as dates), text is never a formula; `MIME_TYPE`. No dependency (ZipArchive) |
| `AjroudSoftwares\AdminBundle\Import\XlsxReader` | `read(path)`: the first visible sheet of an `.xlsx` as `[header, rows]` of text (dates `2026-12-31`, plain numbers); `sniff(bytes)` tells a workbook from a CSV |
| `AjroudSoftwares\AdminBundle\Import\ProfilePresetProvider` | Interface (autoconfigured) of ready-made profiles: `presets()` yields `ProfilePreset`s, listed apart in the profile selects and loaded when no saved profile has their name ([presets](../how-to/import-csv.md#presets)) |
| `AjroudSoftwares\AdminBundle\Import\ProfilePreset` | One preset: `admin`, `kind`, `name`, `settings`, `description`; `fromArray()` reads a profile file. An import column may list alternatives |
| `AjroudSoftwares\AdminBundle\Import\PresetDirectory` | A provider reading a folder of profile files (`*.json`, as the profile bar downloads them) |
| `AjroudSoftwares\AdminBundle\Import\ImportRunner` | `describe(resource)`: what an import can fill, as plain data (fields with label, type and key, lines, modes, rules), for an API or an AI agent; `guess(resource, header)`: settings from column titles; `run(resource, header, rows, settings, save)`: checks or imports rows (flat, or documents with lines), lines numbered by row key; `chunks(resource, header, rows, settings, size)` cuts a table into parts keeping documents whole ([background imports](../how-to/import-csv.md#9-large-files-in-the-background)) |
| `AjroudSoftwares\AdminBundle\Import\BackgroundImports` | Interface of a service running large imports away from the request: `maxRows()`, `start(ImportJob)`, `progress(admin)`; `BACKGROUND_FROM` lines and above go there |
| `AjroudSoftwares\AdminBundle\Import\ImportJob` | An import handed to `start()`: `admin`, `header`, `rows`, `settings`, `file`, `profile`, `user` |
| `AjroudSoftwares\AdminBundle\Import\ImportProgress` | A background import as the page lists it: `id`, `file`, `user`, `at`, `status` (`RUNNING`, `DONE`, `FAILED`), `total`, `done`, `counts`, `errors`, `error`; `percent()`, `isRunning()` |
| `AjroudSoftwares\AdminBundle\Import\ImportSettings` | Settings of an import (fields with column, value and rules; mode; keys; lines): `fromArray(data, header)`, `fromForm(form)`, `toArray()` |
| `AjroudSoftwares\AdminBundle\Import\SessionExchangeStore` | The default for both interfaces (the user's session); your own store can fall back to it before its tables exist |

## Dashboard

| Class | Role |
|---|---|
| `AjroudSoftwares\AdminBundle\Dashboard\DashboardInterface` | Implemented by the app's dashboard service: `build(DashboardBuilder)` ([build the dashboard](../how-to/build-the-dashboard.md)) |
| `AjroudSoftwares\AdminBundle\Dashboard\DashboardBuilder` | `stat()`, `chart()`, `table()`, `links()`, `all()` |
| `AjroudSoftwares\AdminBundle\Dashboard\Widget` | One widget: `width()`, `icon()`, `link()`, `role()`, `cache()`; templates receive it as `widget` |
| `AjroudSoftwares\AdminBundle\Dashboard\ChartData` | What a chart callback returns: `labels()`, `series()`, `toArray()` |

## Menu

### `AjroudSoftwares\AdminBundle\Menu\MenuItem`

Immutable sidebar entry. See [Add menu items](../how-to/add-menu-items.md).

| Method | Returns |
|---|---|
| `static route(string $label, string $route, array $parameters = [], ?string $icon = null)` | A link to a route |
| `static url(string $label, string $url, ?string $icon = null)` | A link to a URL (absolute URLs open in a new tab) |
| `static section(string $label, list<MenuItem> $children, ?string $icon = null)` | A titled group, hidden when empty |
| `withRole(string $role)` | A copy visible only with this role or security attribute |
| `withTranslationDomain(string $domain)` | A copy whose label is translated in this domain (default `messages`) |
| `withActiveRoutes(string $routePrefix)` | A copy also marked active on routes starting with this prefix |
| `withChild(MenuItem $child)` | A copy of a section with one more entry |
| `isSection()` | `true` for a section |

### `AjroudSoftwares\AdminBundle\Event\BuildMenuEvent`

Dispatched once per request when the sidebar is built, after the dashboard and the admins' entries are in.

| Method | Effect |
|---|---|
| `add(MenuItem $item)` | Appends a top-level entry |
| `addToSection(string $section, MenuItem $item)` | Appends to the section with this label (an admin group), or creates it |
| `remove(string $label)` | Removes every top-level entry with this label |
| `items()` | The current top-level entries |

## Your own pages

### `AjroudSoftwares\AdminBundle\Http\AdminResponse`

Static helpers for controllers of your own whose pages can open in the admin's dialog ([add pages](../how-to/add-pages.md)).

| Member | Effect |
|---|---|
| `done(Request $request, string $url)` | After a successful POST: a redirect to `$url`, or, in a dialog, a 204 that closes it and opens `$url` |
| `isModal(Request $request)` | Whether the dialog requested the page |
| `MODAL_HEADER`, `MODAL_DONE_HEADER` | The header names (`X-Admin-Modal`, `X-Admin-Modal-Done`) |

### `AjroudSoftwares\AdminBundle\Routing\AdminUrls`

A service giving admin page URLs from PHP (notification links, emails, reports). In Twig, use `admin_path()`.

| Method | Returns |
|---|---|
| `generate(string $admin, string $action = 'index', int\|string\|null $id = null, array $query = [], int $referenceType = …)` | URL of a page (`index`, `new`, `detail`, `edit`, `delete`) of the admin with this name |
| `forRecord(object\|string $record, string $action = 'edit', int\|string\|null $id = null, int $referenceType = …)` | URL of a page of the admin managing this entity (or class + `$id`), `null` when none does; an admin of the exact class wins over one of a parent class |

## Objects templates receive

| Class | Template variable | Useful members |
|---|---|---|
| `AjroudSoftwares\AdminBundle\Resource\AdminResource` | `resource` | `name()`, `metadata`, `fields`, `config`, `indexFields()`, `detailFields()`, `filterFields()`, `field(name)`, `isEnabled(Action)` |
| `AjroudSoftwares\AdminBundle\Resource\ResourceMetadata` | `resource.metadata` | `name`, `entity`, `label`, `singular`, `icon`, `group`, `role`, `actions`, `action(name)`, `actionsIn(ActionScope)`, `routeName(Action)`, `routePrefix()`, `attribute(Action)` |
| `AjroudSoftwares\AdminBundle\Resource\ActionMetadata` | `action` (confirmation page), items of `admin_actions()` | `name`, `method`, `scope`, `label`, `icon`, `confirm`, `role`, `style`, `needsConfirmation()` |
| `AjroudSoftwares\AdminBundle\Datagrid\ListResult` | `list` (list page) | `items`, `total`, `page`, `perPage`, `pages()`, `first()`, `last()`, `sort`, `direction`, `search`, `filters`, `query(changes)`, `withoutFilter(name)` |

## Configuration and routing

### `AjroudSoftwares\AdminBundle\Config\AdminSettings`

The resolved `ajroud_admin` configuration (also `admin_settings()` in Twig). Inject it in your services if you need the admin's locales or role.

| Member | Value |
|---|---|
| `title`, `role`, `access`, `locales`, `templatesDir`, `primaryColor` | The configuration values |
| `defaultLocale()` | First configured locale |
| `supportsLocale(string $locale)` | Whether the admin offers this language |
| `isRtl(string $locale)` | `true` for Arabic, Persian, Hebrew, Urdu |
| `primaryRgb()` | Primary color as `"r, g, b"` |

### `AjroudSoftwares\AdminBundle\AjroudAdminBundle`

The bundle class. Its configuration is described in the [configuration reference](configuration.md).

### `AjroudSoftwares\AdminBundle\Routing\AdminRouteLoader`

Route loader of type `ajroud_admin` ([routes](routes.md)). Public constants: `TYPE`, `DASHBOARD` (the dashboard route name). `routesFor(ResourceMetadata)` returns the five routes of one admin.
