# Ajroud Suite modules

Each module is a Symfony bundle the core never references (docs/10-editions-plan.md §4). Enterprise modules are developed in the private repository and sold as Composer packages; installed with Composer they live in `vendor/ajroud-suite/<name>`, with the same layout.

| Module | Edition | What it adds |
|---|---|---|
| [automations](automations/README.md) | Enterprise | Rules: when a request arrives, a deal moves or sleeps, or a quote is accepted, create a task, assign or email someone |
| [billing-pro](billing-pro/README.md) | Enterprise | Online quote acceptance (emailed link, client space); later reminders, recurring invoices, payments |
| [cloud](cloud/README.md) | Enterprise | Azure Blob: uploads in Blob (`MEDIA_STORAGE=azure`), off-site database backups, `app:storage:copy` |
| [connectors](connectors/README.md) | Enterprise | Clients, suppliers, products and deals read from Odoo (and, in beta, WooCommerce, ServiceNow, SAP Business One): preview, schedule, history, undo |
| [exchange](exchange/README.md) | Enterprise | Scheduled exports: export profiles emailed or saved in Files (Azure Blob with cloud) daily, weekly or monthly, run history, incremental exports; accounting journals (sales, purchases, payments) with your account codes; large imports (up to 20,000 lines) in the background with progress; bank statements (CSV, Excel, OFX, CAMT.053) matched to invoices and expenses |
| [mcp](mcp/README.md) | Enterprise | Data API writes (read-only in Community) and the MCP server: AI agents (Claude, ChatGPT, Copilot Studio, VS Code, Codex, any MCP client) read and change data through the data API |
| [portal](portal/README.md) | Enterprise | Client space: clients log in, see their quotes and invoices; "Invite" on the client admin |
| [shop](shop/README.md) | Enterprise | Products shown on the public site (categories, search, cart), order requests that arrive as draft quotes |

## Install an Enterprise module

With a licence: the modules are Composer packages (`ajroud-suite/<name>`) in our repository, where the licence is the login (user name = licence id, shown in Paramètres → Licence; password = the licence key). It lists only the modules your licence covers; a revoked, replaced or expired licence gets no updates.

```bash
composer config repositories.ajroud-suite composer https://ajroudsoftwares.tn/composer
composer config http-basic.ajroudsoftwares.tn <licence id> "$SUITE_LICENCE"
composer require 'ajroud-suite/portal:*'    # or automations, billing-pro, cloud, connectors, exchange, mcp, shop
php bin/console app:migrate                 # if the module has migrations (or Paramètres → Migrations)
```

Keep the `:*`, which follows your core's version: Composer's own choice (`^0.32.0`) would never accept 0.33.

`composer config http-basic` saves the login in `auth.json`, which `.gitignore` keeps out of git: never commit it. A module requires a core at least as recent as itself (`ajroud-suite/core`, provided by the root `composer.json`): if Composer refuses it, update the suite first (`git pull`, `composer install`).

Symfony Flex registers the module in `config/bundles.php` (it rewrites the file as a plain list). With Docker, build your own image with the same login: `COMPOSER_AUTH='{"http-basic":{"ajroudsoftwares.tn":{"username":"<licence id>","password":"<licence key>"}}}' docker compose build`.

## Layout of a module

```
modules/<name>/
  src/<Name>Bundle.php      extends App\Module\AbstractModule: moduleName(), label(), edition()
  src/Controller/           attribute routes, loaded by App\Module\ModuleRouteLoader
  src/Admin/                #[AsAdmin] pages, #[AsAdminExtension] buttons/fields on core admins
  src/Entity/               mapped by Doctrine automatically (if present)
  migrations/               namespace AjroudSuite\<Name>\Migrations (if present), run by app:migrate
  templates/                Twig namespace @<Name>
  translations/             messages.{fr,en,ar,es,de,it,pt}.yml, every key in each (TranslationsTest)
  tests/                    namespace AjroudSuite\<Name>\Tests, suite "modules" of phpunit.xml.dist
  README.md                 what it does, what it needs from the app, its extension points
  composer.json             package ajroud-suite/<name> (type symfony-bundle): makes it a sold module, from the release in extra.ajroud-suite.since if set
```

Every class of `src/` is a service (autowired, autoconfigured) except `Entity/` and the bundle class.

## Extension points

A module never edits core files: it listens or implements. Event listeners are classes with `#[AsEventListener]`.

| To | Use |
|---|---|
| Add an admin page | an `#[AsAdmin]` class, or a controller with `#[IsGranted('ROLE_ADMIN')]` and a template extending `admin_layout()` |
| Add buttons or fields to a core admin | `#[AsAdminExtension(CoreAdmin::class)]` (admin bundle) |
| Add a settings page (Paramètres) or a menu entry | listen to the bundle's `BuildMenuEvent`: `$event->addToSection('admin.group.settings', MenuItem::route(…)->withRole('ROLE_ADMIN'))` (example: `modules/mcp/src/AgentMenuListener.php`) |
| Add a dashboard widget | the bundle's `Widget` interface |
| Add markup to the public site | `App\Event\SlotEvent`: check `$event->name`, then `addTemplate()` or `addHtml()`. Slots of the simple site: `head`, `nav.links` and `footer.legal` (`<a>`), `home` (after the home page's header), `contact.after_form`. Pages are cached for everyone: nothing that depends on the visitor |
| Replace the public site's layout or a page | prepend a Twig path without namespace (`prependExtensionConfig('twig', ['paths' => [dir => null]])`): its `base.html.twig`, `main/index.html.twig`… win over the core's; a route of the same name (`main_index`) replaces the core's, module routes being loaded last |
| Make a public page of the module cacheable | route default `_public_cache: true` (`#[Route(…, defaults: ['_public_cache' => true])]`); the page must not touch the session or `app.user` |
| List public pages in `/sitemap.xml` | `App\Event\SitemapEvent::addPage(['fr' => url, 'en' => url, 'ar' => url])` (absolute URLs) |
| Refresh public pages when an entity of the module changes | the entity implements `App\Entity\PublicContent` (`HttpCachePurger` empties the HTTP cache) |
| Add resources to the data API (MCP tools, *Tout exporter*, API docs) | a service implementing `App\Api\ApiResourceProvider`: `resources()` (hand-described, or without `fields` to read the Doctrine mapping) and `publicUrl()` |
| Run scheduled work (every hour) | listen to `App\Event\TickEvent` (`app:tick`, WebJob `tick` / Docker loop): `$event->now`, `$event->report('…')`; catch your own errors (example: `modules/exchange/src/TickListener.php`) |
| React to a new contact or meeting request | `App\Event\ContactReceivedEvent` (saved; runs during the visitor's request, keep it quick) |
| React to an accepted quote | `App\Event\QuoteAcceptedEvent` (dispatched by billing-pro) |
| Stop a quote or invoice from being emailed, or a purchase order from being emailed, received or invoiced | `App\Event\DocumentSendingEvent::refuse('translation.key')`: the admin sees the reason |
| Keep a time entry off an invoice | `App\Event\TimeBillingEvent::refuse()`, asked by `billing-pro` for each entry |
| Add actions to the client's document page | `App\Event\DocumentPageEvent` |
| Provide a core feature | implement its interface: `App\Api\ContentApiWrites`, `App\Api\AgentAccess`, `App\Storage\CloudStorage`, `App\Backup\OffsiteBackups` |
| Show an "Enterprise" hint in a core template | `suite_has_module('portal')` (Twig) or `App\Module\Modules::has()` |

`tests/Application/ExtensionPointsTest.php` shows each event in use.

## Add a module

1. Create the folder above; the namespace is `AjroudSuite\<Name>\`.
2. `composer.json`: add the `autoload` and `autoload-dev` PSR-4 entries, then `composer dump-autoload`.
3. `config/bundles.php`: add the bundle inside the `SUITE_CORE_ONLY` block.
4. Add it to the table above and to `docs/10-editions-plan.md` §3.
5. To sell it, give it a `composer.json` (copy one of the others): the licence server's Composer repository lists every module that has one, versioned `App\Suite::VERSION`.

## Rules

- **The core never uses a module class.** The core offers extension points (admin extensions, events, Twig slots, interfaces) and `App\Module\Modules::has('<name>')` for hints. `composer check` runs the core tests with `SUITE_CORE_ONLY=1` to prove it.
- A module may use core classes (`App\Entity\…`, services). Keep it to what the README lists, so extraction stays a file move.
- The app's `config/packages/security.yaml` keeps module firewalls (Symfony can't merge firewalls from bundles); they are harmless without the module.
