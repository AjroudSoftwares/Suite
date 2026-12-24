# AGENTS.md — Ajroud Suite

Instructions for AI agents (Claude Code, Codex, Cursor…) installing, running, configuring or extending an Ajroud Suite install.
Ajroud Suite is a company website + back office in one Symfony app: public site in seven languages (fr, en, ar, es, de, it, pt) (services, articles, projects, contact form), admin at `/admin` (requests, meetings, prospects, clients and their contact people, notes, deals, tasks, calendar, time, quotes, invoices, credit notes, delivery notes, payments, client statements, sales reports, email texts, suppliers, expenses, products and stock, custom fields, news feeds, files, settings), a data API for agents, export of everything and CSV import.
Documentation for people: https://docs.ajroudsoftwares.tn (source in `docs/site/`).
Map of the docs for machines: [llms.txt](llms.txt). Ready-made Claude Code skills (install, content, upgrade, health): [docs/agents/skills/](docs/agents/skills/README.md). Project-specific rules of this repository's own site: [CLAUDE.md](CLAUDE.md).

## Editions

- **Community** (MIT, this repository): everything in `src/`, `templates/`, `packages/admin-bundle`.
- **Enterprise** (licence key; modules installed with Composer from our repository, the licence is the login: [modules/README.md](modules/README.md#install-an-enterprise-module)): client space (`portal`), online quote acceptance (`billing-pro`), Azure Blob storage and off-site backups (`cloud`), MCP server, Claude connector with review of AI changes, AI prompts and anomaly checks (`mcp`).
- A module without a valid licence keeps working; the admin shows a warning (Paramètres → Licence). Never try to bypass or remove the check: ask the user for a key.

## Install

One command, with Docker (http://localhost:8080, admin at `/admin/`):

```bash
SUITE_ADMIN_PASSWORD='at-least-12-characters' SUITE_COMPANY='Acme' SUITE_WEBSITE='https://acme.example' docker compose up -d --build
```

The first start creates the database, the first admin (`SUITE_ADMIN`, default `admin`) and the company profile; later starts apply migrations and back up the database daily. Everything that must survive lives in the `suite-data` volume (`var/data`: SQLite database, secret, company profile, licence key, backups).

Without Docker (PHP 8.5 with `pdo_sqlite`, `intl`, `sodium`, Composer):

```bash
composer install
echo 'DATABASE_URL="sqlite:///%kernel.project_dir%/var/data/db.sqlite"' >> .env.local
php bin/console suite:install --admin=admin --admin-password='at-least-12-characters' --company='Acme' --website='https://acme.example'
php -S 127.0.0.1:8000 -t public      # or any PHP web server pointed at public/
```

On Azure: one App Service running the same image, data in `/home/data` ([deploy/azure/README.md](deploy/azure/README.md), Bicep template and "Deploy to Azure" button).

`suite:install` is safe to run again: existing tables and users are kept; the company profile is rewritten with the name and website given.

## Configure

| What | Where |
|---|---|
| Company name, website, logo, social links | `var/data/company.yaml` (written by `suite:install`), overrides `config/packages/company.yaml`. Templates read the Twig global `company`; never hard-code the company in a template |
| Emails | `MAILER_DSN` (e.g. `smtp://user:pass@host:587`) and `MAILER_SENDER` (the sender address); `OWNER_EMAILS` receives contact requests; `ALERT_EMAIL_TO` / `ALERT_EMAIL_FROM` receive error alerts |
| Enterprise licence | `SUITE_LICENCE` env var, or the key in `var/data/licence.key` |
| Licence check-in | Once a day the admin asks the licence server for the latest release (Paramètres → Licence, `bin/console suite:licence:check`). It sends the version; with a licence key also the key, the site address and the installed modules. `SUITE_LICENCE_CHECK=0` turns it off; a revoked licence only shows a warning |
| Data API / MCP access | `CONTENT_API_TOKEN` (32+ random characters) + `CONTENT_API_USER` (an admin username) |
| Uploads in Azure Blob (Enterprise `cloud`) | `MEDIA_STORAGE=azure` + the connection string in Paramètres |
| Texts about the company (about page, privacy policy, SEO titles and descriptions, home hero, invoice seller details) | `company/translations/messages.<language>.yml` or `var/data/translations/` (Docker): any key there overrides `translations/`, whose generic texts use `%company%` (the profile's name) |
| Product texts | `translations/messages.{fr,en,ar,es,de,it,pt}.yml`: change all seven files (`TranslationsTest`); never put the company's name in them |

## Change content

Use the admin, or the data API ([docs/08-content-api.md](docs/08-content-api.md)): `GET /api/content` lists every resource and its fields and says whether the install can write (`writable`); `POST` creates, `PATCH` changes (Enterprise edition; Community is read-only: use the admin), nothing is deleted (hide or unpublish). With the Enterprise `mcp` module, connect an MCP client to `POST /api/content/_mcp` with the same token ([modules/mcp/README.md](modules/mcp/README.md)).
Production data is the user's: read first, show the change, write only after they agree, never print the token.

## Operate

- Health: `GET /health` (database, disk, latest backup, storage). Logs: admin → Paramètres → Logs.
- Migrations: admin → Paramètres → Migrations (or `php bin/console app:migrate`: backs up first, runs one at a time). Never `doctrine:migrations:migrate`.
- Backups: `php bin/console app:sqlite --backup --keep=14` (Docker does it daily); off-site copies with the `cloud` module.
- Upgrades: pull the new version, `composer install`, `php bin/console cache:clear`, then run migrations from the admin.
- SQLite means **one** app instance: never scale out to several instances on the same database file.

## Extend

- Admin pages: `#[AsAdmin]` classes in `src/Backoffice/`; buttons or fields on an existing admin: `#[AsAdminExtension]`. Bundle docs: [packages/admin-bundle/AGENTS.md](packages/admin-bundle/AGENTS.md).
- A feature for one customer, or an Enterprise feature: a module in `modules/<name>/` ([modules/README.md](modules/README.md)). The core never uses a module class; modules plug in through admin extensions, routes, events (`App\Event\DocumentPageEvent`) and interfaces (`App\Storage\CloudStorage`, `App\Backup\OffsiteBackups`).
- Rules that tests enforce: public pages never touch the session or the logged-in user (they are cached for everyone); every public page has a title, a meta description and one `<h1>`; user-facing strings exist in fr, en and ar; CSS uses logical properties (the site also renders right-to-left).

## Check before you finish

```bash
composer check     # lints, PHPStan, PHPUnit (also the core alone, without modules)
```

Tests use an in-memory SQLite database. On a fresh checkout, build the styles once first (`php bin/console sass:build`): pages render them. Commit messages: conventional (`feat:`, `fix:`, `docs:`…) with a body saying why.
