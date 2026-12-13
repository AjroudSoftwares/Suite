# Changelog

Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/). Versions: [Semantic Versioning](https://semver.org) from 1.0.

## Unreleased

### Fixed
- Empty checkboxes and radio buttons have a visible border in light and dark mode.

## 0.2.0 - 2026-12-13

### Added
- Admin extensions: `#[AsAdminExtension(SomeAdmin::class)]` on a class extending `AdminExtension` adds fields, settings and `#[AsAction]` buttons to an admin you don't own, for optional bundles and paid modules (docs/how-to/extend-an-admin.md).
- `Fields::get()` returns a declared field, to change its options.
- `editableInList()` field option: change a value from the list page (a one-field form in the cell, a toggle for booleans), with the edit form's validation, CSRF token and save hooks.
- `hideOnCreate()` and `hideOnEdit()` field options: a field on one of the two forms only.
- `Admin::beforeSave()` and `afterSave()` (also on admin extensions): run code when the create or edit form saves a record, without a Doctrine listener.
- Choice fields show enums implementing Symfony's `TranslatableInterface` translated, in lists, detail pages, filters and forms (forms used to render the enum object and fail).
- [Decision 0009](docs/decisions/0009-what-1-0-promises.md): what 1.0 will promise (backward compatibility), and the road to 1.0 in the roadmap.

### Fixed
- The sidebar scrolls to the current page's link when the menu is taller than the screen (it stayed at the top, hiding the active entry).

## 0.1.5 - 2026-12-06

### Changed
- `composer.json` and the README link the docs website (https://ajroudsoftwares.github.io/admin-bundle/).

## 0.1.4 - 2026-12-06

### Fixed
- Docs website: pages use the theme's layout (sidebar, search); GitHub's own build added it through a plugin that Jekyll 4 doesn't have.

## 0.1.3 - 2026-12-06

### Fixed
- Docs website: Liquid is off only for the documentation pages, not for the theme's stylesheets (the 0.1.2 build failed on them). Build checked locally with the workflow's Jekyll 4.

## 0.1.2 - 2026-12-06

### Fixed
- Docs website: GitHub Pages' own Jekyll 3 build read the Twig examples as Liquid and failed. `.github/workflows/pages.yml` now builds `docs/` with Jekyll 4 and Liquid off (decision 0008); set Settings → Pages → Source to GitHub Actions.
- `bin/docs-generate` and the docs tests ignore Windows line endings (a checkout with `core.autocrlf` no longer makes the docs "stale").

## 0.1.1 - 2026-12-06

### Fixed
- `doctrine/dbal` is now a direct requirement (`^4.5`): the bundle uses its classes, and older 4.x versions fail with Symfony 8.1's Doctrine bridge.
- CI: the lowest-dependencies job runs the tests only (PHPStan judges the highest versions); `symfony/error-handler` `^8.1.5` in development, the first version whose handlers are cleaned up between tests.

## 0.1.0 - 2026-12-05

First public release. Built for the back office of [ajroudsoftwares.tn](https://ajroudsoftwares.tn), where it replaces Sonata Admin.

### Added
- The list search also matches translations of searchable fields (Gedmo); `TranslatableAdapter::searchCondition()`.
- Docs website: `docs/_config.yml` lets GitHub Pages publish `docs/` (just-the-docs theme, search).
- How-to: migrate from Sonata Admin (concept map, porting admins and pages, removal steps, pitfalls).
- `AdminUrls` service: admin page URLs from PHP, by admin name or by record.
- `confirm_message` and `confirm_fields` blocks on the action confirmation, to show details and post extra inputs.
- `AdminResponse::done()` for your own pages shown in a dialog (redirect, or 204 that closes the dialog).
- Users without `ajroud_admin.role` are sent from the dashboard to the first admin they may open (admins with their own `role`); the dashboard menu entry needs `ajroud_admin.role`.
- `topbar_items` block in `_topbar.html.twig` for your own top-bar items (badge counters on icon buttons styled); how-to for pages of your own inside the admin.
- Choice fields display multiple values (JSON or simple_array columns) as joined labels.
- Dashboard: a `DashboardInterface` service declares stat cards (with change against a previous period), Chart.js charts (bar, line, doughnut; theme colors; hidden data table for screen readers), latest-record tables and links; each widget loads on its own (`ajroud_admin_widget`), with optional per-user cache and role. Chart.js 4.6.1 vendored from `assets-src/chartjs`.
- Children field (`children()`): the records pointing to this one, listed on the detail page through their admin, with add (parent preselected with `?prefill[…]`), edit and delete in dialogs; saving returns to `?back=…`.
- Money (`money()`, fixed currency or `currencyField`) and percent (`percent()`) fields.
- Dialogs start the tabs, rich text and autocomplete of the page they show; their forms post to the dialog's own URL.
- Ids stored in another form than in URLs (ULID, UUID in binary) are found by their URL value.
- Custom actions: `#[AsAction]` methods on admins, as row (each row and the detail page), batch (selected rows) or page buttons; optional confirmation (batch always), role, icon, style; `ActionResult` (toast, redirect or any response); changes saved after the method; POST + CSRF, records loaded within the admin's scope.
- Built-in "delete selected" batch action and CSV export of the filtered list (every page, 10,000 rows at most, UTF-8 with BOM).
- Dialogs: links with `data-admin-modal` open their page in a `<dialog>` (layout `_modal.html.twig` through `admin_layout()`); delete and confirmed actions use them; full pages without JavaScript.
- Image field (`image()`): upload, replace, remove, thumbnails; files stored through `FileStorage` (default: `public/<uploads_directory>/<folder>/`), old files deleted after the save; "has an image" filter.
- Relation autocomplete (`->autocomplete()`): a search box (ARIA combobox) querying the target admin's new `autocomplete` route, within its scope; submitted ids checked against that scope.
- `admin:make` command: writes an admin class with the guessed fields spelled out.
- Translatable fields as language tabs (default locale first, a dot on missing translations, right-to-left inputs for Arabic, Persian, Hebrew, Urdu); all languages on the detail page. `TranslatableAdapter` with a Gedmo Translatable implementation found automatically; `content_locales` setting.
- Rich-text field (`richText()`, `RichTextType`): Tiptap 3 editor vendored as one file, loaded only where used; HTML cleaned on save and display (`ajroud_admin.rich_text` sanitizer).
- List field (`list()`, `ListType`): a JSON or simple_array list of strings, one per line.
- `admin:debug` shows translatable fields.
- Admins: a class with `#[AsAdmin]` extending `Admin` gets list, create, edit, detail and delete pages. Zero configuration guesses fields from Doctrine metadata; `fields()` declares each field once with its pages; `configure()` sets sorting, paging and disabled pages; `query()` scopes records (lists, pages and filters).
- Field types: id, text, textarea, email, url, integer, number, boolean, choice (array or backed enum), date, datetime, relation (single or multiple).
- List page: search over text fields, filters per field type shown as removable chips, sortable headers, pagination, empty states, cards on small screens.
- Forms: Bootstrap 5 theme, error summary linking to inputs, save / save and continue / save and add another, unsaved-changes warning.
- Delete confirmation page, POST with CSRF only; toasts for flash messages.
- Security attributes `ADMIN_<NAME>_<ACTION>` (voter) and admin entries in the menu, grouped by `group`; `BuildMenuEvent::addToSection()`, `MenuItem::withActiveRoutes()`.
- Template resolution per admin and per field (`templates/<dir>/<admin>/…`, `->template()`).
- `admin:debug` command, with `--format=json`.
- Layout: sidebar (collapsible to icons, off-canvas on small screens), top bar, light/dark/automatic theme, right-to-left for Arabic, Persian, Hebrew and Urdu.
- Menu built from `MenuItem` value objects, extended with `BuildMenuEvent`; role-restricted entries and sections.
- Dashboard page (empty state until widgets arrive).
- Language menu for the admin interface, remembered in the session; interface in English, French and Arabic.
- Template resolution: app overrides in `templates/<templates_dir>/` extend `@AjroudAdmin/` templates.
- Configuration: `title`, `role`, `locales`, `templates_dir`, `theme.primary`.
- Documentation tooling: `bin/docs-generate` (generated reference, `llms.txt`, `llms-full.txt`, front matter and example checks), `AGENTS.md`.
