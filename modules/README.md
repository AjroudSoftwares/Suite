# Ajroud Suite modules

Each folder is a module: a Symfony bundle the core never references (docs/10-editions-plan.md §4). Enterprise modules move to private repos in phase E3 (`AjroudSoftwares/suite-<name>`). Until then they live here, with the same layout they'll have there.

| Module | Edition | What it adds |
|---|---|---|
| [billing-pro](billing-pro/README.md) | Enterprise | Online quote acceptance (emailed link, client space); later reminders, recurring invoices, payments |
| [cloud](cloud/README.md) | Enterprise | Azure Blob: uploads in Blob (`MEDIA_STORAGE=azure`), off-site database backups, `app:storage:copy` |
| [mcp](mcp/README.md) | Enterprise | Data API writes (read-only in Community) and the MCP server: AI agents (Claude Desktop, Claude Code, any MCP client) read and change data through the data API |
| [portal](portal/README.md) | Enterprise | Client space: clients log in, see their quotes and invoices; "Invite" on the client admin |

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
```

Every class of `src/` is a service (autowired, autoconfigured) except `Entity/` and the bundle class.

## Add a module

1. Create the folder above; the namespace is `AjroudSuite\<Name>\`.
2. `composer.json`: add the `autoload` and `autoload-dev` PSR-4 entries, then `composer dump-autoload`.
3. `config/bundles.php`: add the bundle inside the `SUITE_CORE_ONLY` block.
4. Add it to the table above and to `docs/10-editions-plan.md` §3.

## Rules

- **The core never uses a module class.** The core offers extension points (admin extensions, events, Twig slots, interfaces) and `App\Module\Modules::has('<name>')` for hints. `composer check` runs the core tests with `SUITE_CORE_ONLY=1` to prove it.
- A module may use core classes (`App\Entity\…`, services). Keep it to what the README lists, so extraction stays a file move.
- The app's `config/packages/security.yaml` keeps module firewalls (Symfony can't merge firewalls from bundles); they are harmless without the module.
