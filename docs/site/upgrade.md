---
title: Upgrade
nav_order: 9
description: Upgrade an Ajroud Suite install with Docker, on Azure or with plain PHP; migrations and backups.
---

# Upgrade

Every upgrade backs up the database before running migrations, one at a time. The public site always works before a migration has run; the notes below say which admin pages wait for it.

| Install | Upgrade |
|---|---|
| Docker | `git pull && docker compose up -d --build` (your own image with modules: rebuild it with the same `COMPOSER_AUTH`) |
| Azure (public image) | restart the App Service: `az webapp restart -g my-suite -n my-suite` |
| Without Docker | `git pull`, `composer install --no-dev -o`, `php bin/console cache:clear`, `php bin/console app:migrate` |
| Enterprise modules | after `git pull`: `composer update 'ajroud-suite/*'`, then `php bin/console cache:clear` and Paramètres → Migrations ([details](#enterprise-modules)) |

Paramètres → Licence shows the latest release, from the daily check-in. Containers apply migrations at start. Elsewhere, open Paramètres → Migrations: it lists pending migrations, backs up, and runs them. Never run `doctrine:migrations:migrate` directly.

If something goes wrong, the backups are in Paramètres → Sauvegardes (and in `var/data/backups`). Each is a complete SQLite file.

With Claude Code, ask it to "upgrade the suite": the repository's `suite-upgrade` skill does the steps above and checks `/health` afterwards.

## Enterprise modules

- **Once, if you installed modules before 0.33.0:** open `composer.json`. A module written `"^0.32.0"` never gets a newer version, and `composer update` says "Nothing to modify". Ask again for each module you have, with `:*`:

  ```bash
  composer require 'ajroud-suite/mcp:*' 'ajroud-suite/portal:*'
  ```

  From then on, `composer update 'ajroud-suite/*'` is enough.
- **If `git pull` stops on a conflict in `composer.lock`:** `git checkout --theirs composer.lock`, run the Composer command above (it adds your modules back), then `git add composer.lock` and `git commit`.
- Paramètres → Licence lists the modules; `composer show 'ajroud-suite/*'` gives their versions, which should be the core's.

## Notes by version

### 0.34.0: a stronger CRM, restore, online shop, connectors

- **CRM**: phone, website, source and owner on clients and prospects; why a deal was lost; sleeping deals; sales performance; duplicates found and merged. **Your own deal stages** in Paramètres → Deal stages; until you change them, the pipeline keeps the ones it has.
- **Restore**: `php bin/console app:restore` puts a full export (*Tout exporter*) back, on this install or an empty one. It refuses to replace existing data unless you ask with `--replace` (Import and export).
- **Imports**: ready-made profiles for HubSpot, Salesforce, Shopify, WooCommerce and Google Contacts; the profile that fits a file is proposed, and an empty cell can leave the existing value.
- **Shop** (Enterprise, `shop`, new): your products on your public site; orders arrive as draft quotes (Shop).
- **Connectors** (Enterprise, `connectors`, new): clients, suppliers, products and deals read from Odoo and, in beta, WooCommerce, ServiceNow and SAP Business One; webhooks to Zapier, Make, n8n or your own code.
- **Automations** (Enterprise, `automations`, new): a task, an assignment or an alert when something happens in your sales (Automations).
- **Update the core and the modules together.** The three new modules need this version or later, and are included in the current licences for all modules. To add them: Install a module.
- **Migrations**: two in the core; two in `connectors`, one each in `shop` and `automations`. Containers apply them at start; elsewhere run them right after updating, from Paramètres → Migrations: the pages of clients, prospects and deals wait for the first one.

### 0.33.0: safer AI connections, a security fix

- **Security:** the admin's return addresses (`?back=`) only accept a page of your own site. Update even if you use no AI app.
- **AI apps** (`mcp` module): connections made before stay connected, with their permissions and at the same address. The approval page now says whether the app's name is confirmed and where you return to, and Paramètres → AI agents shows the latest calls: app, person, tool, record and field names, never their content.
- An access is closed at once when an old refresh token comes back, since someone else may have copied it: connect the app again.
- Tool calls with an unknown argument or a value of the wrong type are now refused, with what is accepted.
- **Data API and AI apps:** HTML sent to rich text fields is cleaned like in the admin's editor. Tables and `<div>` blocks are removed with their content.
- Arabic text is found however it is written (vowel marks, forms of alef, ya and ta marbuta), and texts over 20,000 bytes are no longer cut.
- **Reviewing AI changes:** accents and Arabic are readable in the before and after, and rejecting a change shows its confirmation.
- Deleting a record deletes the images of its image fields, unless another record uses them. A record and its translations are saved together or not at all.
- **Update the core and the modules together.** Modules installed before this version need one command more, or they stay on the old one: see [Enterprise modules](#enterprise-modules).
- **Migration** (`mcp` module): one (two new tables, five columns). Containers apply it at start; elsewhere run it right after updating, from Paramètres → Migrations. Until then, connected AI apps get a "try again later" answer; everything else works. The Community edition has no migration.

### 0.32.0: custom fields

- **Custom fields** (Paramètres → Custom fields): your own fields on clients and prospects, products, deals and suppliers: text, number, date, yes/no or a choice from a list. They appear in the forms and on the record's page, in the list if you tick *In the list*, in CSV import and export, and in the data API and the full export (`customFields` on the record; `custom_field` lists the definitions). The technical name and the type are set when the field is created; deleting a field deletes its values.
- **Migration**: one (a new table, and a column on four tables). Containers apply it at start; elsewhere run it right after updating, from Paramètres → Migrations: the client, prospect, product, deal and supplier pages wait for it.

### 0.31.0: delivery notes

- **Delivery notes** (Billing → Delivery notes, BL-0001…): *Delivery note* on a quote or an invoice makes a draft with what is still to deliver; lower the quantities for a partial delivery, the next note carries the rest. Printed without prices, with a delivery address and boxes for the signatures. *Deliver* takes the stock-tracked products out of the stock, once. Sales staff make and deliver them, accountants see them. In the data API and the export (`delivery_note`, `delivery_note_line`).
- **Migration**: one (two new tables). Run it from Paramètres → Migrations before using delivery notes.

### 0.30.0: quote validity and follow-up

- **Quote validity**: new quotes stand 30 days (Paramètres → Billing, 0 for none); the date shows on the quote and can be changed on each one. Once it has passed, a sent quote is *Expired* and can no longer be accepted online. Existing quotes keep no date.
- **Quote follow-up** (Enterprise, `billing-pro`): opt-in in Paramètres → Payment reminders, a sent quote that nobody accepted is emailed again once, N days after sending (7 by default), with its own email text (*Quote follow-up* in Paramètres → Email texts).
- **AI check** (Enterprise, `mcp`): `unanswered_quote`, quotes sent over 14 days ago, still valid and not accepted.
- **Migrations**: two (a column on quotes and on billing settings; the follow-up table of `billing-pro`). Run them from Paramètres → Migrations; until then the follow-up stays off.

### 0.29.0: statements by email

- **Email to the client** on the statement page: the client receives a link (valid 60 days, no account needed) to the statement of the chosen period, in their language; the email's subject and message can be written in Paramètres → Email texts (*Statement of account*, `%ref%` is the period and `%total%` the closing balance).
- No migration.

### 0.28.0: client statements

- **Statement of account** on a client's or prospect's page: its sent invoices, credit notes and payments over a period, with the balance brought forward, a running balance and the balance at the end, per currency. Printable or saved as PDF from the browser, in the client's language (or any other). For whoever may open invoices.
- No migration.

### 0.27.0: sales reports, email texts

- **Reports** (Billing menu): what clients still owe by how late it is (not due, 1–30, 31–60, 61–90, over 90 days), and sales of a month, quarter or year by client and by product (before tax, credit notes taken off). Each table prints and downloads as CSV. For whoever may open invoices.
- **Email texts** (Paramètres): write the subject and message of the quote, invoice, payment reminder and purchase order emails, in each language; `%ref%`, `%total%`, `%due%` and `%client%` are filled in on sending. Empty fields keep the built-in text.
- **Run the migration with the upgrade** (one new table). Until it has run, emails use the built-in texts and the Email texts page cannot save.

### 0.26.0: client overview, notes, contact people, calendar

- **A client's page** (and a prospect's) opens with what it was invoiced and still owes (overdue apart), its open quotes, the weighted pipeline, the time not invoiced yet and the next tasks, and ends with its history: documents, payments, deals, meetings and tasks done, newest first. Each part only for a role that may open those records.
- **Notes** on every record's page: a call, what the client asked, a reminder for the team. Who may change the record writes them; the author or an administrator deletes them. They are in the data API (`note`), so an AI can read and add them, and they go with their record.
- **Contact people** at a client or prospect: name, role, e-mail, phone, one marked main. When the client has no e-mail of its own, documents and reminders go to its main contact. In the data API as `contact_person`.
- **Calendar** (Sales menu): meetings, tasks due, unpaid invoices due and expected deal closes, one month at a time; *Only mine* keeps your tasks and deals.
- For module authors: a record's notes come with `App\Service\Notes`; staff roles see contact people (`contact-person` in `access`).
- **Run the migration with the upgrade** (two new tables). Containers do it at start; without Docker, run `php bin/console app:migrate` right after `composer install`. Until it has run, pages show no notes and clients' pages an error.

### 0.25.0: dollars and four more languages

- **Main currency** in Paramètres → Billing (dollar, euro, dinar, any other): new quotes, invoices, expenses, deals and purchase orders start with it, and the price list is in it. Until you choose one, it is the currency most of your quotes and invoices use. Currencies are now picked from a menu instead of typed. Amounts are never converted: when a purchase order is in another currency, type its prices.
- **Spanish, German, Italian and Portuguese**, next to English, French and Arabic: the admin, the public site, documents, emails and the client space. To keep fewer languages on your public site, set `app.site_locales` (First settings); your own texts in `var/data/translations/` need a file per language.
- **A client's language**: set it on the client, and its documents, automatic reminders and invitations use it.
- For module authors: the languages are in `%kernel.enabled_locales%` and `%app.site_locales%` (public site, an array); `ContentResources::LOCALES` and `EmailLocale::LOCALES` are gone.
- **Run the migrations with the upgrade**: until they have run, the pages of clients, prospects and billing settings show an error. Containers do it at start. Without Docker, run `php bin/console app:migrate` right after `composer install`.

### 0.24.0: bank statements

- With the `exchange` module (Enterprise): **Billing → Bank** imports the statement you download from your bank (CSV, Excel, OFX or CAMT.053). For each line it proposes the open invoice, the unpaid expense or the payment already typed in that fits best, by amount, number and name. You confirm; the payment is recorded and the invoice closed. Each line can be undone, and statements may overlap.
- One migration, in the module (one new table). Until it runs, the page only says so.

### 0.23.0: access by role

- Two new roles for your team, in the *Users* page: **Sales** (requests, clients, quotes, deals, tasks and time; sees invoices) and **Accountant** (invoices, payments, expenses, purchases, VAT; sees quotes). See Your team. Existing users keep what they have.
- An invoice made from a quote now keeps the quote's lines. Before, only the total was copied.
- **Imports**: *Create missing related records* now only creates what the user may create in the admin.
- For module authors: custom actions need the right to edit; mark those that only show or print with `#[AsAction(readOnly: true)]`. New admins stay closed to these roles until you add them to `access` in `config/packages/ajroud_admin.yaml`.
- No migration.

### 0.22.0: local invoicing

- **Decimals**: amounts are rounded to what their currency has. Dinars keep their 3 decimals (they were cut to 2), so the VAT of an existing dinar invoice can change by a few millimes. Euros and dollars do not change.
- **Stamp duty** (*timbre fiscal*): set the amount and currency in Paramètres → Billing, and each new invoice in that currency gets it after VAT. Off by default. It can be changed per invoice, and expenses have the field too.
- **Tax number** of clients and prospects, printed on their quotes and invoices.
- **Withholding tax**: a new payment method for the part the client keeps back, so the invoice is settled.
- The accounting journals (`exchange` module) have an account for each; check them with your accountant.
- **Run the migration with the upgrade**: until it has run, the pages of invoices, clients, expenses and the dashboard show an error. Containers do it at start. Without Docker, run `php bin/console app:migrate` right after `composer install`.

### 0.21.0: attachments

- Every record's page (client, invoice, expense, purchase order…) has an **Attachments** card: contracts, delivery notes, PDFs, up to 20 MB per file. Only administrators can open them. They are deleted with the record.
- They are stored with the private files (`LOCAL_FILES_DIR`, or Azure Blob with the `cloud` module) and included in *Export everything*. The data API lists them as `attachment`, read-only, without the files.
- **Privacy fix**: photos of receipts on expenses used to be stored with the site's public images, so someone who guessed the address could open them. New ones are private, and the hourly job (`app:tick`) moves the old ones. Run `php bin/console app:tick` to move them right after upgrading.
- One migration (one new table). Until it runs, the card does not appear.

### 0.20.0: send orders, partial deliveries

- Purchase orders: **Send to the supplier** emails a private link (valid 60 days) to view and print the order. **Receive** now asks what arrived on each line, so a delivery can come in several parts; cancelling a partly received order closes it.
- With the `mcp` module, an order an AI created or changed cannot be sent, received or invoiced before you approve the change, and `find_anomalies` reports late deliveries.
- For module authors: `DocumentSendingEvent::$document` can now also be a `PurchaseOrder`.
- One migration (two columns). Until it runs, only the purchase order pages do not work.

### 0.19.0: purchase orders

- *Purchases → Purchase orders*: order from a supplier with lines from your products (their purchase price is filled in), print the order or save it as PDF, then **Receive** adds the products to the stock and **Record the supplier's invoice** creates the expense.
- In the data API as `purchase_order` and `purchase_order_line`. AI apps can prepare orders, reviewed like the rest; receiving is a button in the admin.
- One migration (two new tables). Until it runs, only the purchase order pages do not work.

### 0.18.0: records stay linked

- The database now refuses to delete a record that others need, such as a client with quotes or invoices, or a supplier with expenses; the admin says so. Deleting anything else applies its rule: an invoice's payments go with it, a client's tasks stay without a client.
- Users can still be deleted: what they created stays, without their name.
- Paramètres → Sauvegardes lists links to records deleted before this version. Nothing breaks if you leave them; `php bin/console app:sqlite --repair-links` backs the database up, then repairs them.
- No migration. If you run your own schema changes on SQLite, turn foreign keys off first (`PRAGMA foreign_keys = OFF`); `app:migrate` does it for you.

### 0.17.0: invoice the time spent

- The `billing-pro` module adds *Invoice the time* to time entries (selected rows) and to clients (all their unbilled time): one draft invoice per client, one line per entry, with the VAT rate and currency of the client's latest invoice. Deleting the invoice frees its time.
- The `mcp` module reports billable time left uninvoiced (check `unbilled_time`) and offers the prompt `invoice_time`. Time recorded by an AI is invoiced only once approved.
- No migration.

### 0.16.0: connect any AI app

- The `mcp` module now accepts the login addresses of Cursor (its own `cursor://` scheme), VS Code and Codex (a local port picked at login), besides Claude and web apps such as ChatGPT and Copilot Studio. Steps for each app: Connect your AI.
- No migration, and nothing to change: existing connections keep working.

### 0.15.0: a simple public site

The public site is now simple on purpose: home, about, contact, privacy policy, a documentation link (`documentation` in the company profile, empty to hide it) and the login button, with a new light design. The services pages, meeting requests, articles, projects, announcements and the RSS reading space are gone from the Community edition.

- **Your data stays.** Services and meeting requests are still in the admin (quotes, invoices and prospects use them). The tables of articles, projects, announcements and feeds stay in the database, untouched, but nothing shows or exports them any more. To keep a copy in JSON, run Paramètres → Sauvegardes → *Tout exporter* **before** upgrading.
- **Old links:** `/{locale}/services`, `/insights`, `/myspace` now answer 404. If search engines know them, link to the contact page from your new home page or redirect them at your web server.
- **Your own texts:** the home page reads `site.intro` and the cards `site.card_*`; override them in `company/translations/` or `var/data/translations/` like any text.
