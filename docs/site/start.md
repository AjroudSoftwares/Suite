---
title: Get started
nav_order: 2
description: Install Ajroud Suite with Docker, on Azure in one click, or with plain PHP; load demo data; first settings.
---

# Get started

## With Docker

```bash
git clone https://github.com/AjroudSoftwares/Suite.git && cd Suite
SUITE_ADMIN_PASSWORD='at-least-12-characters' SUITE_COMPANY='Acme' SUITE_WEBSITE='https://acme.example' docker compose up -d --build
```

Open http://localhost:8080. The admin is at `/admin/`, user `admin` (or the name in `SUITE_ADMIN`).

What the first start does:

- creates the SQLite database, the first admin and the company profile.

What every later start does:

- backs up the database;
- applies new migrations;
- keeps a daily backup (14 days).

Everything that must survive lives in the `suite-data` volume: database, secret, company profile, licence key, backups.

## On Azure

[![Deploy to Azure](https://aka.ms/deploytoazurebutton)](https://portal.azure.com/#create/Microsoft.Template/uri/https%3A%2F%2Fraw.githubusercontent.com%2FAjroudSoftwares%2FSuite%2Fmain%2Fdeploy%2Fazure%2Fazuredeploy.json)

The template sets up one App Service (Linux, B1 is enough) running the public image. Its data sits on the App Service's persistent storage (`/home/data`). From the command line:

```bash
az group create -n my-suite -l westeurope
az deployment group create -g my-suite -f deploy/azure/main.bicep \
  -p siteName=my-suite companyName='Acme' adminPassword='at-least-12-characters' ownerEmails=you@example.com
```

Keep **one instance**: SQLite is a single file, so never scale out. To update, restart the app: it pulls the latest image, backs up the database and runs migrations. Details: [deploy/azure](https://github.com/AjroudSoftwares/Suite/tree/main/deploy/azure).

## Without Docker

You need PHP 8.5 with `pdo_sqlite`, `intl` and `sodium`, plus Composer.

```bash
composer install
echo 'DATABASE_URL="sqlite:///%kernel.project_dir%/var/data/db.sqlite"' >> .env.local
php bin/console suite:install --admin=admin --admin-password='at-least-12-characters' --company='Acme' --website='https://acme.example'
php -S 127.0.0.1:8000 -t public
```

In production, point any PHP web server at `public/`. `suite:install` is safe to run again: it keeps existing tables and users.

## Try it with demo data

```bash
php bin/console suite:demo:load        # Docker: docker compose exec suite php bin/console suite:demo:load
```

This adds a fictional company to the install:

- clients and prospects, a price list with stock;
- quotes and invoices with lines, payments, a credit note;
- suppliers and expenses;
- deals, tasks and time entries;
- a few planted anomalies.

It also creates the admin login `demo` / `demo`. Run it on a test install, not on your real data.

To run a public demo, set `SUITE_DEMO=1`. The data is then reset at each start and every 24 hours, the site shows a banner, and the shared demo login cannot open settings or change website content.

## First settings

| What | Where |
|---|---|
| Company name, website, logo, social links | `var/data/company.yaml` (written by `suite:install`) |
| Texts about your company (about page, privacy policy, SEO, invoice seller details) | `var/data/translations/messages.<language>.yml`: any key there overrides the defaults |
| Main currency (new documents, price list), stamp duty | Paramètres → Billing, or `suite:install --currency=USD` |
| Languages of the public site | `app.site_locales` in `config/packages/company.yaml`, or under `parameters` in `var/data/company.yaml`; the first one is the default, and the language of payment reminders to clients without one |
| Language of a client's documents, reminders and invitations | *Language* on the client; otherwise chosen when sending |
| Emails | `MAILER_DSN` (e.g. `smtp://user:pass@host:587`), `MAILER_SENDER`; contact requests go to `OWNER_EMAILS` |
| Enterprise licence | `SUITE_LICENCE`, or paste it in Paramètres → Licence |
| Data API token (scripts) | `CONTENT_API_TOKEN` (32+ random characters) + `CONTENT_API_USER` (an admin username) |

## Your team

Add people in *Users* and tick what they do. A user can have several roles.

| Role | Works on | Only sees |
|---|---|---|
| Administrator | Everything, settings and users included | |
| Sales | Requests, meetings, prospects, clients, deals, tasks, time, quotes | Invoices, price list |
| Accountant | Invoices, credit notes, recurring invoices, payments, expenses, suppliers, purchase orders, clients, VAT and accounting journals | Prospects, quotes, price list, stock movements, time |

Files attached to a record follow the record: who sees it opens them, who works on it adds and deletes them. To change what a role opens, or add your own, edit `access` in `config/packages/ajroud_admin.yaml` ([how it works](https://github.com/AjroudSoftwares/Suite/blob/main/packages/admin-bundle/docs/how-to/restrict-access.md)).

## Operate

- **Health**: `GET /health` (database, disk, latest backup, storage).
- **Logs**: Paramètres → Logs.
- **Migrations**: Paramètres → Migrations, or `php bin/console app:migrate`. It backs up first, then runs one migration at a time.
- **Backups**: Paramètres → Sauvegardes, or `php bin/console app:sqlite --backup --keep=14`.
- **Upgrade**: see Upgrade.
