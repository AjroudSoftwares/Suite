# Ajroud Suite modules

Each module is a Symfony bundle the core never references (docs/10-editions-plan.md §4). Enterprise modules are developed in the private repository and sold as Composer packages; installed with Composer they live in `vendor/ajroud-suite/<name>`, with the same layout.

| Module | Edition | What it adds |
|---|---|---|
| [billing-pro](billing-pro/README.md) | Enterprise | Online quote acceptance (emailed link, client space); later reminders, recurring invoices, payments |
| [cloud](cloud/README.md) | Enterprise | Azure Blob: uploads in Blob (`MEDIA_STORAGE=azure`), off-site database backups, `app:storage:copy` |
| [mcp](mcp/README.md) | Enterprise | Data API writes (read-only in Community) and the MCP server: AI agents (Claude Desktop, Claude Code, any MCP client) read and change data through the data API |
| [portal](portal/README.md) | Enterprise | Client space: clients log in, see their quotes and invoices; "Invite" on the client admin |

## Install an Enterprise module

With a licence: the modules are Composer packages (`ajroud-suite/<name>`) in our repository, where the licence is the login (user name = licence id, shown in Paramètres → Licence; password = the licence key). It lists only the modules your licence covers; a revoked, replaced or expired licence gets no updates.

```bash
composer config repositories.ajroud-suite composer https://ajroudsoftwares.tn/composer
composer config http-basic.ajroudsoftwares.tn <licence id> "$SUITE_LICENCE"
composer require ajroud-suite/portal        # or billing-pro, cloud, mcp
php bin/console app:migrate                 # if the module has migrations (or Paramètres → Migrations)
```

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
  translations/             messages.{fr,en,ar}.yml, every key in all three
  tests/                    namespace AjroudSuite\<Name>\Tests, suite "modules" of phpunit.xml.dist
  README.md                 what it does, what it needs from the app, its extension points
  composer.json             package ajroud-suite/<name> (type symfony-bundle): makes it a sold module
```

Every class of `src/` is a service (autowired, autoconfigured) except `Entity/` and the bundle class.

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
