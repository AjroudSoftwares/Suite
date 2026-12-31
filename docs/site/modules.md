---
title: Modules and licence
nav_order: 7
description: Ajroud Suite editions, Enterprise modules, how the licence works and how to install a module with Composer or Docker.
---

# Modules and licence

The Community edition is the whole app, free and MIT: website, back office, CRM, billing, purchases, stock, export, CSV import, data API (read). Enterprise features are separate modules, sold with a yearly licence.

| Module | What it adds |
|---|---|
| `mcp` | Data API writes, the MCP server and the AI connector for Claude, ChatGPT, Copilot and any MCP app (OAuth, permissions per resource), review of AI changes, AI prompts, anomaly checks |
| `portal` | Client space: clients log in and see their quotes and invoices; *Invite* on the client admin |
| `billing-pro` | Online quote acceptance from the emailed link or the client space; automatic payment reminders and quote follow-up; *Invoice the time*: hours spent become draft invoices |
| `connectors` | Clients, suppliers, products and deals read from Odoo and, in beta, WooCommerce, ServiceNow and SAP Business One: preview, on demand or scheduled, history, undo. It only reads the other system. Webhooks: signed calls when records change |
| `shop` | Shop: your products on your public site, with categories, search and a cart; orders arrive as draft quotes |
| `automations` | Automations: follow-up tasks, assignment and alerts when a request arrives, a deal moves or sleeps, or a quote is accepted |
| `cloud` | Uploads in Azure Blob storage, off-site database backups |

The licence includes 24/7 support and a few days of custom development each year. Prices are on the [product page](https://ajroudsoftwares.tn/en/suite).

## Install a module

The modules are Composer packages in our repository. **Your licence is the login**:

- user name: the licence id, shown in Paramètres → Licence;
- password: the licence key.

The repository lists only the modules your licence covers.

```bash
composer config repositories.ajroud-suite composer https://ajroudsoftwares.tn/composer
composer config http-basic.ajroudsoftwares.tn <licence id> "$SUITE_LICENCE"
composer require 'ajroud-suite/mcp:*'      # or portal, automations, billing-pro, cloud, connectors, exchange, shop
php bin/console app:migrate                # or Paramètres → Migrations
```

Keep the `:*`: Composer then takes the module version made for your core at each update. Without it, it stays on the version you installed first.

Installing a module changes `composer.json`, `composer.lock`, `symfony.lock` and `config/bundles.php`: commit them in your copy, or the next `git pull` is refused.

`auth.json` (where Composer keeps the login) is ignored by git: never commit it. A module requires a core at least as recent as itself. If Composer refuses, upgrade the suite first.

With Docker, build your own image with the same login:

```bash
COMPOSER_AUTH='{"http-basic":{"ajroudsoftwares.tn":{"username":"<licence id>","password":"<licence key>"}}}' docker compose build
```

## The licence

- Set it with `SUITE_LICENCE`, or paste it in Paramètres → Licence. It is checked offline (signed key).
- Once a day, the admin asks our server for the latest release and whether the licence is still valid. It sends the version, the licence key, the site address and the installed modules. `SUITE_LICENCE_CHECK=0` turns this off.
- A missing, expired or revoked licence **never blocks a feature**. The admin shows a warning, and the Composer repository stops serving updates.
