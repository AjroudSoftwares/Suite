# Changelog

Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/). Versions: [Semantic Versioning](https://semver.org) from 1.0.

## Unreleased

## 0.8.0 - 2026-12-31

Easier imports. No migration.

### Added
- **Imports: an empty cell can leave the existing value.** A new option, *An empty cell leaves the existing value*, on for files mapped by hand. Saved profiles keep emptying values until you tick it and save them again; in settings, `keepFilled: true`.
- **Imports recognise the file.** Without a chosen profile, the ready-made profile that fits the column names is proposed, one click to apply (block `import_suggestion`).
- `ImportRunner::run()` takes an optional `$match`, which finds the existing record of a row for a caller that knows more than the key fields, and returns `records`, the id of the record behind each row.

### Fixed
- Imports: a relation to a parent class (Doctrine inheritance) given by its id is found in the admin of any subclass, not only the first.

## 0.7.1 - 2026-12-29

Update if you use `ajroud_admin.publishing`, then read again what is approved or planned: changes made before the update did not end its approval. No migration.

### Fixed
- **What was approved could change before it went online.** In 0.7.0, a person without the right to publish, or an AI app, could change an approved or planned record, which kept its approval and went online unread. Such a change now sends the record back to review and cancels its planned publication, for the edit form, the quick edit, imports and their undo, sources, restored versions and AI apps. The record's page says who changed it and when. With `perLanguage()`, only the languages that show the change are concerned. Those who may publish can correct a record without ending its approval, and a plan to take something offline stays (docs/how-to/publish-content.md).

### Changed
- `admin_states()` has a new key, `returned`: who ended an approval, and when. If you replaced `publishing/_card.html.twig` or `publishing/_schedule.html.twig`, show `state.returned`, and the rows whose `planned.state` is `cancelled` (their `planned.error` is the name of who changed the record).

## 0.7.0 - 2026-12-28

One release for everything since 0.3.0: 0.4 to 0.6 were never published. It has a security fix, so update even if you use none of the new features. The larger ones are off until you enable them.

### Security
- Return addresses (`?back=`, also the one sent to a dialog) are checked in one place, `LocalUrl::filter()`, which accepts only a path of the site: values that some browsers read as another site are refused, and the list page is used instead. If your own controllers read a return address from the request, use it there too.

### Upgrading from 0.3
- Most apps: `composer update ajroudsoftwares/admin-bundle`, then clear the cache. No table or column is added until you enable a module.
- If you wrote a `TranslatableAdapter`, a `beforeSave()` or a Doctrine `postFlush` listener, read *Changed* below.
- Each module you enable adds tables; generate a migration ([decision 0012](docs/decisions/0012-optional-features.md)):

  | Module | Tables |
  |---|---|
  | `mcp` | `mcp_client`, `mcp_grant`, `mcp_permission`, `mcp_call`, `admin_change`; also a firewall and a route import (docs/how-to/connect-ai-apps.md) |
  | `publishing` | `admin_language_state`, `admin_revision`, `admin_schedule`, `admin_change` |
  | `editing` | `admin_open_form` |
  | `sources` | `admin_source` |
  | `comments` | `admin_comment` |
  | `media` | `admin_media` |
  | `two_factor` | `admin_two_factor` |
  | `search` | `admin_search_queue` |
- A template of yours that replaces `crud/form.html.twig` without extending it does not show the notice above a proposed change.
- `AdminVoter` answers a new attribute, `ADMIN_<NAME>_PUBLISH`: rename a custom one of yours with the same name.

### Added
- Interface in Spanish, German, Italian and Portuguese (add `es`, `de`, `it`, `pt` to `ajroud_admin.locales`); imports read yes and no in those languages too.
- `Field::path()`: a field read and written at a property path, such as a key of a JSON column (`extra[size]`), in forms, pages, CSV import and export; not sortable, searchable nor filterable (docs/how-to/extend-an-admin.md, user-defined fields).
- `RecordFiles::flushDeletions()`: the same clean-up of files for code of yours that deletes records (docs/how-to/upload-images.md).
- Access by role: `ajroud_admin.access` opens some admins to a role, to see, edit or delete (docs/how-to/restrict-access.md). Security attribute `ADMIN_<NAME>_RUN` for custom actions, and `#[AsAction(readOnly: true)]` for those that change nothing. Imports only create missing related records the user may create. Without `access`, nothing changes.
- MCP server (`ajroud_admin.mcp`, off by default): AI apps such as Claude connect with one address, a person logs in and approves them, and they list, read, create and update the records of the admins opened on the new *AI apps* page: no access, read, drafts, or write for each admin. They go through the access rules, `Admin::query()` and the edit form, never delete, and are logged without values. At the *drafts* level a change that would be public waits until a person saves it from the edit form (docs/how-to/connect-ai-apps.md, [decision 0010](docs/decisions/0010-mcp-server-in-the-bundle.md)).
- `AdminConfig::agents()`: fields AI apps never set or see, how a draft is prepared, and what is public.
- `ToolProvider`, `PromptProvider`, `AppsSection`, `PermissionSubjects`: your own tools, prompts, page sections and permission lines.
- `form_change` block in `crud/form.html.twig`.
- Publishing module (`ajroud_admin.publishing`, off by default), for the admins that call `$config->publishing('status')`: a workflow (draft, in review, approved, published, or your own Symfony workflow), a right to publish (`publish` level of `ajroud_admin.access`, `ADMIN_<NAME>_PUBLISH`), and `perLanguage()`, one state for each content language. Someone without the right can change what is published, but their change waits for someone who has it (docs/how-to/publish-content.md, [decision 0011](docs/decisions/0011-publishing-in-the-bundle.md)).
- History (`$config->revisions()`): the last versions of each record, who made them (AI apps are marked), a word-by-word comparison and restore; `Revisions::record()` for your own code (docs/how-to/keep-revisions.md).
- Preview links (`$config->preview()`): signed, for 1, 7 or 30 days, never indexed nor cached; the page of your site asks `PreviewLinks::isValid()` (docs/how-to/preview-content.md).
- `Publications` for your site's pages: `onlyLive()`, `isLive()`, `liveLanguages()`.
- `<admin>_submit` tool for AI apps; where an admin has a workflow they never publish, whatever their level.
- `history_list` and `history_comparison` blocks (`publishing/history.html.twig`); Twig functions `admin_revision_event`, `admin_revision_fields`.
- `detail_publishing` and `list_held` blocks; Twig functions `admin_states`, `admin_transitions`, `admin_held_changes`; command `admin:publishing:init`.
- Safe editing (`ajroud_admin.editing`, off by default; `$config->safeEditing()`): unsaved text is kept and can be brought back, people see who else has the record open, and two changes of the same field no longer overwrite each other silently (docs/how-to/edit-together.md).
- Scheduled publishing (`$config->publishing()->schedulable()`): those who may publish choose when a record goes online or offline, for each language; `admin:publishing:run` or `Schedules::run()` does it (docs/how-to/schedule-publishing.md).
- Media library (`ajroud_admin.media`, off by default): an *Images* page, *Choose from the library* in every image field, alternative text by language, credit, licence and where each image is used; `admin_media()` and `MediaLibrary` for your site, `admin:media:index` for existing images (docs/how-to/media-library.md).
- Content blocks: `$fields->blocks('extras')`, a field beside rich text for quotes, callouts and references, in the order the editor chooses, with your own types and templates; `admin_blocks()` shows them on your site (docs/how-to/content-blocks.md).
- Sources and citations (`ajroud_admin.sources`, off by default; `$config->sources()`): each record has its sources, texts cite them with `[^1]`, and what still says `[source?]` or cites a source that does not exist is not published; `admin_cite()` and `admin_sources()` for your site, `<admin>_sources` and `<admin>_add_source` for AI apps (docs/how-to/cite-sources.md).
- Moderation of what visitors write: extend `ModerationAdmin` for an entity that implements `Moderated`, and get tabs for pending, approved and spam, and buttons to approve or mark as spam, one by one or several at once. An AI app can never approve (docs/how-to/moderate-comments.md).
- `#[AsAction(domain: …)]` and `ActionResult::withDomain()`: translation domain of a button's label and message.
- `list_moderation` block in `crud/index.html.twig`.
- Editorial comments (`ajroud_admin.comments`, off by default; `$config->comments()`): on a record, a field or a selected passage, with answers and *resolved*; AI apps can read and add them (docs/how-to/comment-on-content.md).
- Two-factor login (`ajroud_admin.two_factor`, off by default; `true` or `required`): a code from an authenticator app after the password, eight recovery codes, `admin:two-factor:reset` for a lost phone (docs/how-to/two-factor-login.md).
- Search of your site (`ajroud_admin.search`, off by default; `$config->siteSearch([...])`): Meilisearch, or an engine of yours, always has the public texts of each language; `SiteSearch` finds them, `admin:search:index` fills it, `admin:search:sync` sends what waited (docs/how-to/search-your-site.md).
- MCP resources: a `ResourceProvider` gives connected AI apps texts to read (a style guide, a glossary); prompts and resources can depend on a role and on a line of the permission table (docs/how-to/guide-ai-apps.md).
- The tests also run on PostgreSQL and MySQL (`ADMIN_TEST_DATABASE_URL`).
- Checks of accessibility, right-to-left pages, readable colors and speed with 100,000 records (docs/concepts/quality-checks.md); theme variables `--admin-secondary-text`, `--admin-success-text` and `--admin-danger-text`.
- `detail_sources` and `detail_comments` blocks in `crud/detail.html.twig`.
- `form_editing` block in `crud/form.html.twig`; Twig function `admin_input_labels`.

### Changed
- **A `TranslatableAdapter` of your own:** in `searchCondition()`, return `TextSearch::contains($query, $column, $parameter)` instead of `LOWER(column) LIKE :parameter`. The text filters call this method too, so its query aliases must be unique per `$parameter`.
- `beforeSave()` runs inside the transaction that saves the record, so what it writes to the database is undone if the save fails; keep slow work (HTTP calls, emails) in `afterSave()`, which runs after the commit. Doctrine `postFlush` listeners of your app now run before that commit when the admin saves a form.

### Fixed
- Arabic text is found however it is written: vowel marks, Quranic signs and tatweel are ignored, `أ إ آ ٱ` match `ا`, `ى` matches `ي`, and `ة` matches `ه`, in the list search, the autocomplete, the text filters and translations. Stored text is not changed, and no column is added (docs/how-to/search-text.md).
- Rich text is saved whole: texts over 20,000 bytes (about 10,000 Arabic letters) were cut without a message, by the default limit of Symfony's HTML sanitizer.
- `%` and `_` typed in a search or a text filter are ordinary characters.
- Text filters also look into translations, as the search does.
- Deleting a record deletes the files of its image fields: from the delete page, *Delete selected* and the undo of an import. Files another record still uses are kept, also when an image is replaced or removed. A storage error is logged and no longer fails the request. Files left by earlier deletes are not cleaned up.
- A record and its translations are saved in one transaction: a failure in between saves neither, and the files uploaded with the form are deleted.
- Imports that create missing related records work without a session (a worker, an import resumed by a scheduled job).
- The installation guide said that Symfony Flex registers the bundle: add it to `config/bundles.php` yourself.
- The table of a `children` field on a detail page no longer breaks words letter by letter.
- PostgreSQL: an id or a filter that is not a number (`/admin/article/abc`), and an import that finds related records by name, ended in an error. MySQL: a name such as `3 rivers` found record 3.
- The menu highlighted two entries when the name of one admin starts like another's (`guide` and `guide-comment`).
- Secondary and delete buttons, links in buttons and neutral badges were slightly too pale on the page background, in both themes. *Cancel* links and tabs now have the brand color.

## 0.3.0 - 2026-12-19

### Added
- `#[AsAdmin(menu: false)]`: an admin without a menu entry, reached from another admin (a `children` field's records).
- CSV import: `AdminConfig::importable()` adds an Import button to the list; upload, guessed column mapping, a check of every line, then import of the valid ones through the create form (docs/how-to/import-csv.md).
- CSV import: per-field source (a column or a fixed value) and transformation rules (`trim`, `map:`, `multiply:`, `date:`, `find:`…), create / update / upsert / skip modes with key fields, creation of missing related records, an exact dry run in a rolled-back transaction, and the rejected lines to download.
- Import profiles (save, apply, load, delete, JSON download and upload) and history with undo, stored through the `ProfileStore` and `ImportHistory` interfaces (session by default, `SessionExchangeStore`).
- Export page (`/admin/<name>/export/custom`): columns in any order with fields of related records, CSV options (separator, encoding, decimals, dates) or JSON, a period on a date field, the list's filters, a preview, and export profiles listed in the list's Export menu; `ProfileExporter::export()` runs them from code (docs/how-to/export-profiles.md). `ListQuery::all()` takes a refining closure.
- Documents with lines: the import groups rows by a document key into a parent and records of its `children` field (each through its own admin's form, all or nothing per document); the export gives one row per child when a column of a `children` field is chosen. Relations to an abstract parent class (a client or a prospect) are found through the parent class.
- Excel files: the import reads `.xlsx` (first visible sheet, dates and numbers typed) and offers an Excel template; the export page and the list's Export menu write `.xlsx` (typed cells, bold frozen header with filters). `XlsxReader` and `XlsxWriter`, without dependency (needs `ext-zip`, now suggested).
- `ProfileExporter::export()` takes a `refine` closure adding query conditions (incremental exports).
- Presets: ready-made import and export profiles from `ProfilePresetProvider` services or a `PresetDirectory` of profile files, listed apart, adjustable (saving under a preset's name) and restorable (deleting it); import columns can list alternatives, matched ignoring case, accents and punctuation.
- Background imports: with a `BackgroundImports` service, the import page takes larger files and hands imports above 300 lines to it, listing their progress (block `import_background`); `ImportRunner` runs settings on rows or on parts of a table (`chunks()`, documents kept whole), describes what an import can fill (`describe()`, for APIs and AI agents) and guesses settings from a header (`guess()`), `ImportSettings::fromForm()`. Import forms no longer carry a CSRF token, so imports run without a session.
- `showOnIndex()` field option: a textarea or rich text field in the list (and in `children` tables), where they are left out by default.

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
