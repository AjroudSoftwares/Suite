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
| `AjroudSoftwares\AdminBundle\Upload\RecordFiles` | Service deleting files no record uses any more: `flushDeletions(EntityManagerInterface $manager)` instead of `flush()` after your `remove()` calls, `deleteUnused(list<string> $values)` ([upload images](../how-to/upload-images.md#delete-records-from-your-own-code)) |
| `AjroudSoftwares\AdminBundle\Datagrid\TextSearch` | The "contains" comparison of the search, for your own queries and `searchCondition()`: `bind($query, $parameter, $text)` (false when there is nothing to search), `contains($query, $expression, $parameter)` (a DQL condition), `normalize($text)`, and the `LETTERS` compared as another one ([search text](../how-to/search-text.md)) |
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
| `AjroudSoftwares\AdminBundle\Import\ImportRunner` | `describe(resource)`: what an import can fill, as plain data (fields with label, type and key, lines, modes, rules), for an API or an AI agent; `guess(resource, header)`: settings from column titles; `run(resource, header, rows, settings, save, match = null)`: checks or imports rows (flat, or documents with lines), lines numbered by row key; `match` finds the existing record of a flat row, and the result's `records` has the id of the record behind each row; `chunks(resource, header, rows, settings, size)` cuts a table into parts keeping documents whole ([background imports](../how-to/import-csv.md#9-large-files-in-the-background)) |
| `AjroudSoftwares\AdminBundle\Import\BackgroundImports` | Interface of a service running large imports away from the request: `maxRows()`, `start(ImportJob)`, `progress(admin)`; `BACKGROUND_FROM` lines and above go there |
| `AjroudSoftwares\AdminBundle\Import\ImportJob` | An import handed to `start()`: `admin`, `header`, `rows`, `settings`, `file`, `profile`, `user` |
| `AjroudSoftwares\AdminBundle\Import\ImportProgress` | A background import as the page lists it: `id`, `file`, `user`, `at`, `status` (`RUNNING`, `DONE`, `FAILED`), `total`, `done`, `counts`, `errors`, `error`; `percent()`, `isRunning()` |
| `AjroudSoftwares\AdminBundle\Import\ImportSettings` | Settings of an import (fields with column, value and rules; mode; keys; lines; `keepFilled`: an empty cell leaves an existing value): `fromArray(data, header)`, `fromForm(form)`, `toArray()` |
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

### `AjroudSoftwares\AdminBundle\Http\LocalUrl`

Checks a return address that comes from the request (`?back=…`, a hidden input) before you redirect to it.

| Member | Returns |
|---|---|
| `filter(mixed $value)` | `$value` when it is a path of this site, such as `/admin/article?page=2`; `null` for anything else (another site, `//host`, a backslash, a control character, not a string) |

### `AjroudSoftwares\AdminBundle\Routing\AdminUrls`

A service giving admin page URLs from PHP (notification links, emails, reports). In Twig, use `admin_path()`.

| Method | Returns |
|---|---|
| `generate(string $admin, string $action = 'index', int\|string\|null $id = null, array $query = [], int $referenceType = …)` | URL of a page (`index`, `new`, `detail`, `edit`, `delete`) of the admin with this name |
| `forRecord(object\|string $record, string $action = 'edit', int\|string\|null $id = null, int $referenceType = …)` | URL of a page of the admin managing this entity (or class + `$id`), `null` when none does; an admin of the exact class wins over one of a parent class |

## Connected AI apps (MCP module)

Services exist only with `ajroud_admin.mcp` enabled; see [Connect AI apps](../how-to/connect-ai-apps.md).

### `AjroudSoftwares\AdminBundle\Mcp\ToolProvider`

Interface, one method: `tools(): iterable<Tool>`. A service implementing it offers its tools to connected apps, found by autoconfiguration.

### `AjroudSoftwares\AdminBundle\Mcp\Tool`

| Argument | Meaning |
|---|---|
| `name`, `description`, `title` | Name (letters, digits, `_`, `-`, 64 at most), what the AI is told, what people see |
| `handler` | `Closure(array $arguments): array`, called with arguments already checked against `properties` |
| `properties`, `required` | JSON Schema of each argument, and the names of the required ones |
| `readOnly` | The tool changes nothing |
| `role` | Role or security attribute (`ADMIN_ARTICLE_EDIT`) the user must have |
| `subject`, `level` | Line of the permission table that must be opened, and how far (`AccessLevel::Read` by default) |

A tool the user or the permissions do not allow is not listed, and calling it answers as for an unknown name.

### `AjroudSoftwares\AdminBundle\Mcp\ToolError`

`new ToolError(string $message, array $details = [])`: throw it from a tool for a mistake the AI can correct. The message and details are sent to it. Any other exception is logged and answered without its message.

### `AjroudSoftwares\AdminBundle\Mcp\PromptProvider` and `AjroudSoftwares\AdminBundle\Mcp\Prompt`

`prompts(): iterable<Prompt>` offers ready-made requests people pick in their AI app: `new Prompt(name, description, Closure(array $arguments): string $text, arguments: [['name' => …, 'required' => true]], title: …, role: …, subject: …)`. `role` and `subject` limit who sees it, as for a tool.

### `AjroudSoftwares\AdminBundle\Mcp\ResourceProvider` and `AjroudSoftwares\AdminBundle\Mcp\Resource`

`resources(): iterable<Resource>` gives AI apps texts to read: `new Resource(uri, name, description, Closure(): string $text, mimeType: 'text/markdown', role: …, subject: …)`. See [Guide AI apps](../how-to/guide-ai-apps.md).

### `AjroudSoftwares\AdminBundle\Mcp\AccessLevel`

Enum of the levels of the *AI apps* page: `None`, `Read`, `Draft`, `Write`. `includes(AccessLevel $needed)` compares two of them.

### `AjroudSoftwares\AdminBundle\Mcp\AgentPermissions`

| Method | Does |
|---|---|
| `level(string $subject)` | The level chosen for an admin, `None` by default |
| `allows(string $subject, AccessLevel $needed)` | Whether it reaches that level |
| `table()`, `save(array $levels)` | What the page shows, and saves |

### `AjroudSoftwares\AdminBundle\Mcp\PermissionSubjects`

Interface, one method: `subjects()`, the lines of the permission table (`name => ['label' => …, 'levels' => [AccessLevel::None, …]]`). Every admin by default; alias it to your own service when your tools work on something else.

### `AjroudSoftwares\AdminBundle\Mcp\AppsSection`

Interface, one method: `render(): string`, HTML of a card added to the *AI apps* page. Escape what you put in it.

### `AjroudSoftwares\AdminBundle\Mcp\CurrentAgent`

The app making the current request: `app()`, `username()`, `grantId()` (`null` when the request does not come from a connected app).

### `AjroudSoftwares\AdminBundle\Mcp\McpAuthenticator` and `AjroudSoftwares\AdminBundle\Mcp\AgentTokens`

`McpAuthenticator` is the authenticator and entry point of the server's firewall. An authenticator of your own can use `AgentTokens`: `authenticate(string $token): ?AgentGrant`, and `challenge(bool $invalidToken)`, the `WWW-Authenticate` header of a `401`. Copy the connection's id to the security token (attribute `AgentTokens::TOKEN_ATTRIBUTE`), or the app is refused.

### `AjroudSoftwares\AdminBundle\Mcp\Entity\AgentClient` and `AjroudSoftwares\AdminBundle\Mcp\Entity\AgentGrant`

An app (`getName()`, `getRedirectUris()`, `getMetadataUrl()`) and one approval of it by a person (`getClient()`, `getUsername()`, `getStatus()`, `getLastUsedAt()`, `revoke()`). Tokens are stored as hashes only.

### `AjroudSoftwares\AdminBundle\Config\AgentRules`

What `$config->agents()` returns ([admin class](admin-class.md)): `protect()`, `hide()`, `draft()`, `publicWhen()`; read with `isProtected()`, `isHidden()`, `isPublic()`.

## Publishing (publishing module)

These classes exist only with `ajroud_admin.publishing: true` ([Publish content](../how-to/publish-content.md)).

### `AjroudSoftwares\AdminBundle\Publishing\Publications`

For the pages of your site: `onlyLive(QueryBuilder $query, string $alias, ?string $locale = null): QueryBuilder` keeps the published records, `isLive(object $record, ?string $locale = null): bool` tells about one, `liveLanguages(object $record): list<string>` gives the languages it is published in. Without a locale: the main language.

### `AjroudSoftwares\AdminBundle\Publishing\Revisions`

`record(object $record, ?string $note = null): void` adds the change your own code made to the history of the record; call it after the flush ([Keep revisions](../how-to/keep-revisions.md)).

### `AjroudSoftwares\AdminBundle\Publishing\Schedules`

`run(): int` makes the planned publications whose time has come and returns how many; the command `admin:publishing:run` calls it ([Schedule publishing](../how-to/schedule-publishing.md)).

### `AjroudSoftwares\AdminBundle\Publishing\PreviewLinks`

`isValid(Request $request): bool` tells whether a page was opened with a preview link that still works ([Preview content](../how-to/preview-content.md)).

### `AjroudSoftwares\AdminBundle\Block\BlockType`

`new BlockType(string $name, string $label, array $fields, array $labels = [])`: a kind of [content block](../how-to/content-blocks.md). `$fields` gives each input its kind: `BlockType::TEXT`, `LONG_TEXT`, `RICH_TEXT`, `URL`, or choices (value => label). `BlockType::builtIn()` returns `text()`, `quote()`, `callout()` and `reference()`.

### `AjroudSoftwares\AdminBundle\Media\MediaLibrary`

`of(?string $file): ?Media` and `add(string $file, string $name = ''): Media` ([media library](../how-to/media-library.md)).

### `AjroudSoftwares\AdminBundle\Media\Entity\Media`

An image: `file`, `name`, `alt(string $locale)`, `getAlts()`, `credit`, `licence`, `username`, `createdAt`.

### `AjroudSoftwares\AdminBundle\Moderation\ModerationAdmin`

Abstract base of an admin for what visitors write ([moderate comments](../how-to/moderate-comments.md)). `status(Fields $fields): Field` adds the status; `statusProperty(): string` names its property (`status`); its `configure()` disables the *Add* page and sets the rules for AI apps.

### `AjroudSoftwares\AdminBundle\Moderation\Moderated`

Interface of such an entity: `getModerationStatus(): ModerationStatus`, `moderate(ModerationStatus $status): void`.

### `AjroudSoftwares\AdminBundle\Moderation\ModerationStatus`

Enum: `Pending`, `Approved`, `Spam`.

### `AjroudSoftwares\AdminBundle\Search\SiteSearch`

`search(string $admin, string $text, ?string $locale = null, int $limit = 20, int $offset = 0): SearchResult`, for the search page of your site ([Search your site](../how-to/search-your-site.md)).

### `AjroudSoftwares\AdminBundle\Search\SearchResult`

`hits` (list of `SearchHit`, best first) and `total` (about how many records match).

### `AjroudSoftwares\AdminBundle\Search\SearchHit`

`record` (your entity) and `extracts` (field => HTML: the text around the words found, escaped, with `<mark>`).

### `AjroudSoftwares\AdminBundle\Search\SearchUnavailable`

Thrown when the search engine does not answer or refuses.

### `AjroudSoftwares\AdminBundle\Search\SearchEngine`

Implement it, and alias it to your service, to use another engine than Meilisearch: `configure()`, `put()`, `remove()`, `clear()`, `find()`.

### `AjroudSoftwares\AdminBundle\Search\EngineResult`

What `SearchEngine::find()` returns: `texts` (record id => field => plain text, with `MARK` and `UNMARK` around the words found) and `total`.

### `AjroudSoftwares\AdminBundle\Source\Sources`

`of(object $record): list<Source>` and `cite(string $html, object $record): string`, for the pages of your site ([Cite sources](../how-to/cite-sources.md)).

### `AjroudSoftwares\AdminBundle\Source\Entity\Source`

One source: `number`, `title`, `author`, `publisher`, `date`, `locator`, `url`; as a string, one line. Read it, do not create one yourself.

### `AjroudSoftwares\AdminBundle\Config\PublishingRules`

What `$config->publishing()` returns ([admin class](admin-class.md)): `perLanguage()`, `workflow()`; read with `isPerLanguage()`, `getWorkflow()`, `livePlaces()`, `isLive(string $place)`, `reaches(array $places)`.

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
