---
title: Architecture
summary: How a request flows through the bundle, which class does what, and where each concern lives in the code.
applies_to: 0.1
related: [concepts/design-rules.md, concepts/template-resolution.md, reference/php-api.md]
---

# Architecture

## When the container is compiled

`#[AsAdmin]` classes are tagged by autoconfiguration; `AdminPass` reads the attributes (the only reflection) and gives `ResourceRegistry` a plain array of metadata plus a service locator of the admin objects. `AdminRouteLoader` turns the metadata into routes.

## Request flow

```
GET /admin/article/12/edit                   route ajroud_admin_article_edit {_admin: article, id: 12}
  → LocaleListener                           ?_locale=xx or the session picks the admin language
  → firewall + access_control                (the app's security)
  → CrudController::edit                     one controller for every admin
      ResourceRegistry::get('article')       runs ArticleAdmin::fields() and configure() once per request
      AdminVoter                             ADMIN_ARTICLE_EDIT: page enabled + the admin's role or ajroud_admin.access
      ListQuery::find()                      Admin::query() scope applies: out of scope → 404
      CrudFormFactory                        one Symfony form type per field type
      TemplateResolver                       templates/admin/article/crud/form.html.twig → … → @AjroudAdmin/crud/form.html.twig
  → layout.html.twig                         admin_menu() → MenuBuilder (dashboard + admins) → BuildMenuEvent listeners
```

The list page goes through `ListQuery::list()`: scope, joins for the relations shown, search, filters (`FilterApplier`), both comparing text with `TextSearch`, sort, then Doctrine's `OffsetPaginator`.

## Code map

| Folder | Responsibility |
|---|---|
| `src/AjroudAdminBundle.php` | Configuration tree, service loading, AssetMapper path for the bundle's assets |
| `src/Attribute/` | `#[AsAdmin]` |
| `src/Resource/` | `Admin` base class, `ResourceMetadata`, `AdminResource`, `ResourceRegistry` |
| `src/Field/` | `Fields` (builder), `Field`, `FieldType`, `Page`, `FieldGuesser` (Doctrine metadata) |
| `src/Datagrid/` | List queries: `ListQuery`, `FilterApplier`, `TextSearch`, `ListResult` |
| `src/Form/` | `CrudFormFactory`: fields → Symfony form |
| `src/Security/` | `AdminVoter` (`ADMIN_<NAME>_<ACTION>`) |
| `src/Command/` | `admin:debug` |
| `src/DependencyInjection/` | `AdminPass` (compile-time collection of admins) |
| `src/Config/` | Configuration objects (`AdminSettings`, `AdminConfig`, `Action`) |
| `src/Controller/` | HTTP entry points, thin: check access, call one service, render (`DashboardController`, `CrudController`) |
| `src/Event/` | Events the app listens to (`BuildMenuEvent`) |
| `src/EventListener/` | The bundle's own listeners (`LocaleListener`) |
| `src/Menu/` | Menu items (input), entries (resolved output), builder |
| `src/Routing/` | The `ajroud_admin` route loader |
| `src/Twig/` | Twig functions, template resolution, icons |
| `config/services.php` | Every service, listed explicitly: the container is the map of the bundle |
| `templates/` | Layout, dashboard, `crud/` pages and partials, `field/` display templates (one per type) |
| `assets/` | Theme CSS, layout JS, vendored Bootstrap CSS (left-to-right and right-to-left builds) |
| `translations/` | Interface messages, domain `AjroudAdmin` |
| `tools/`, `bin/docs-generate` | Documentation generator (not shipped as API) |
| `tests/App/` | Demo app used by the functional tests; it loads `docs/examples/` |
| `src/Publishing/` | Publishing module, off by default ([decision 0011](../decisions/0011-publishing-in-the-bundle.md)): `RecordStates` (state in each language), `Transitions` (rights and checks), `LiveGuard` (changes that wait), `ApprovalGuard` (changes that end an approval), `Publications` (for the site); services in `config/publishing.php` |
| `src/Editing/` | Safe editing, off by default ([decision 0012](../decisions/0012-optional-features.md)): `EditSessions` (conflicts, unsaved text), `OpenForms` (its table); services in `config/editing.php` |
| `src/Module/` | `OptionalModules`: the switch, services, entities and tables of each optional feature; its routes are in `src/Routing/ModuleRoutes.php` |
| `src/Moderation/` | `ModerationAdmin`, base of an admin for public comments; `Moderated`, the interface of their entity |
| `src/Media/` | Media library, off by default: `MediaLibrary` (for the site), `MediaUsage` (where an image is used) |
| `src/Search/` | Search of the site, off by default: `SiteSearch` (for the site), `SearchEngine` (Meilisearch or yours), `SearchQueue` (what changed), `SearchIndexer` (sends the public texts) |
| `src/TwoFactor/` | Two-factor login, off by default: `TwoFactorListener` (holds a login back until its code), `Enrolments` (who has one, are codes right), `Totp`, `QrCode` |
| `src/Comment/` | Editorial comments, off by default: `Comments` (threads, answers), `CommentAccess` (who reads and writes them) |
| `src/Block/` | Content blocks: `BlockType` (a kind of block), `Blocks` (reads and cleans the stored JSON), `BlockRenderer` (their templates, `templates/blocks/`) |
| `src/Source/` | Sources and citations, off by default: `Sources` (for the site), `SourceCheck` (what stops publishing), `Citations` (the marks); services in `config/sources.php` |
| `src/Change/` | `admin_change`: changes held for a person, shared by the MCP and publishing modules |
| `src/Mcp/` | MCP module, off by default ([decision 0010](../decisions/0010-mcp-server-in-the-bundle.md)): `OAuth/` (login of AI apps), `Server/` (protocol, tools, activity log), `Record/` (tools made from the admins, held changes), `Apps/` (the *AI apps* page), `Entity/`; services in `config/mcp.php` |

## Assets

The bundle registers its `assets/` folder in AssetMapper under the `ajroud-admin/` prefix. The layout links `ajroud-admin/vendor/bootstrap/bootstrap(.rtl).min.css`, `ajroud-admin/admin.css` and the `ajroud-admin/admin.js` module. Nothing goes through the app's importmap, and nothing needs compiling.
