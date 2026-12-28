# Data API

A JSON API to read and change the application's data without the admin: the site content (services, articles, projects,
announcements) and the business data (visitor requests, meetings, prospects, clients, quotes, invoices, notifications, news feeds).
It exists so that Claude (or a script) can apply changes on request. Code: `src/Controller/Api/ContentApiController.php`,
resources: `src/Api/ContentResources.php`, tests: `tests/Application/ContentApiTest.php`.

**Editions:** reading is Community; writing (`POST`, `PATCH`) needs the Enterprise edition (a module providing `App\Api\ContentApiWrites`, today `modules/mcp`). Without it, writes answer 403 and `GET /api/content` says `"writable": false`. This site has it.

**Not in the API, on purpose:** passwords and roles (admin accounts are read-only, so a leaked token cannot create or take over
an account), file uploads (use the admin), and deleting anything (hide or unpublish instead, so every change can be undone).

**AI apps (Claude connectors) connect with OAuth instead of the token** (Enterprise module `mcp`, [its README](../modules/mcp/README.md)): an admin approves each app and chooses, in Paramètres → AI agents, which resources they may read or change.

**The token gives access to personal and financial data.** Treat it like the admin password: only in the App Setting and in your
`.env.local`, changed if it may have leaked.

## 1. Setup

| Where | Setting | Value |
|---|---|---|
| Azure App Service → Environment variables | `CONTENT_API_TOKEN` | A random secret of 32+ characters, e.g. `openssl rand -hex 32`. Saving restarts the app |
| Azure App Service → Environment variables | `CONTENT_API_USER` | The admin username the API acts as (needs `ROLE_ADMIN`), e.g. `admin`. Recorded as author of each change |
| Your PC, `.env.local` (gitignored) | `PROD_CONTENT_API_TOKEN` | The same token, so Claude can call the API without the token ever being typed in a chat or committed |

The API answers 401 to everything while either App Setting is empty. To revoke access, change or empty the token.

Rate limits (`ApiRateLimiter`, `config/packages/rate_limiter.yaml`): `API_RATE_LIMIT` requests a minute per token (default 300) and `API_RATE_LIMIT_ANONYMOUS` per IP without one (default 60), on `/api/*` and `/oauth/*`, counted before authentication; `0` turns a limit off. Past it: 429 with `Retry-After`. Answers carry `X-RateLimit-Limit` and `X-RateLimit-Remaining`; MCP tool sub-requests are not counted twice.

## 2. Requests

Base URL: `https://your-site.example/api/content` (the path kept its first name). Header on every request: `Authorization: Bearer <token>`. Bodies are JSON.

| Request | Does |
|---|---|
| `GET /api/content` | Lists the resources and their fields (this page in machine form) |
| `GET /api/content/{resource}` | Items of a resource, all languages: `?limit=100` (max 500) `&offset=0`, oldest first, with `total` |
| `GET /api/content/{resource}/{id}` | One item |
| `POST /api/content/{resource}` | Creates an item. Answers 201 with the item |
| `PATCH /api/content/{resource}/{id}` | Changes only the fields sent. Answers 200 with the whole item |

Errors: 400 (wrong field, type or value, with a message saying which), 401 (token), 403 (the API user is not an admin),
404 (unknown resource or id), 405 (DELETE), 422 (entity validation).

**Translated fields** are objects with any of `fr`, `en`, `ar`: `{"title": {"en": "Code audit"}}` changes only the English title.
`fr` is the default language: it is stored in the entity's own table, the others in the Gedmo translation table (`ext_translations`).
Sending `null` or `""` for a language removes that text. A plain string for a translated field is refused, so a language is never guessed.

Every response item has `id`, its fields, `createdAt`/`updatedAt` when the entity has them, and `url` (the French public page, for services and articles).
Ids are integers, except quotes, invoices and signatures (ULIDs, 26 characters; the admin's 36-character form works too).
Links to other items are ids: `"prospect": 4`, `"services": [1, 3]` (a list replaces the whole set).
Every write is logged with field names only, never values (`Content API: updated service #3 (title, disabled)`, visible in the admin's Logs page) and empties the page cache, so the site shows the change at once.

## 3. Content: field mapping

Types: `string` (max 255 characters), `html` (cleaned on write with the rules of the admin's rich text editor: `<p>`, `<h2>` to `<h4>`, lists, `<b>`, `<i>`, `<a href>`, `<img>`, `<blockquote>`, `<pre>`…; any other element is removed **with its content**, tables and `<div>` included, and so are classes, styles and scripts; the answer shows what was kept),
`bool`, `datetime` (`2026-11-27` or `2026-11-27T09:00:00+01:00`), `url` (`https://…` or a site path starting with `/`), `enum`, `ref` (id of another resource).

### `service`: table `service`
| Field | Type | Translated | Shown on the site |
|---|---|---|---|
| `title` | string | yes | Card title (home, /services), page `<h1>` and `<title>`, footer links, the contact and booking forms. The page address is built from it (`/fr/services/3-mon-titre`); old addresses redirect |
| `description` | html | yes | Service page body. Its **first 157 characters** are the card text and its first 160 the Google description, so start with a one-sentence summary. The page is only indexed by Google once the text reaches **300 characters** |
| `disabled` | bool | | `true` hides the service everywhere and it can no longer be booked |
| `images` | | | Read-only (admin uploads) |

Required to create: `title.fr`. A language without a title is not shown in that language's lists.

### `article`: table `article` (Insights)
| Field | Type | Translated | Shown on the site |
|---|---|---|---|
| `title` | string | yes | Card, page `<h1>`, feed. **An article exists in a language only if its title is translated into it** (no hreflang otherwise) |
| `summary` | string | yes | Card text and Google description (otherwise the start of the content) |
| `content` | html | yes | Page body |
| `publishedAt` | datetime | | `null` = draft (hidden), a future date = scheduled, a past date = published. The menu item "Articles" appears once one is published |

Required to create: `title.fr`. Create as a draft, check, then set `publishedAt`.

### `project`: table `project`
| Field | Type | Translated | Shown on the site |
|---|---|---|---|
| `title` | string | yes | Home page "Our projects" card |
| `description` | string | yes | Card text |
| `link` | url | | "Visit the website" button |
| `disabled` | bool | | `true` hides the card |
| `image` | | | Read-only (admin uploads) |

### `sticky_flash`: table `sticky_flash` (announcements)
| Field | Type | Translated | Shown on the site |
|---|---|---|---|
| `label` | enum | | Colour: `primary`, `secondary`, `success`, `danger`, `warning`, `info`, `light`, `dark` |
| `header` | string | yes | Bold title of the pop-up card |
| `content` | html | yes | Card text |
| `disabled` | bool | | `true` hides it |

One card shows at a time, in order of id. A visitor who closed a card never sees that id again (remembered in their browser):
editing a card does not show it again to them; to announce something new, create a new one and disable the old one.

### `button`: table `button` (inside an announcement)
| Field | Type | Translated | Shown on the site |
|---|---|---|---|
| `stickyFlash` | ref | | The announcement (`sticky_flash` id) it belongs to |
| `label` | string | yes | Button text |
| `url` | url | | Where it goes |
| `type` | enum | | Style: `primary`, `secondary`, `success`, `danger`, `warning`, `info`, `light`, `dark`, `outline-primary`, `link` |

Required to create: `stickyFlash`, `url`, `label.fr`.

## 4. Business data: field mapping

Generated from the code with `php bin/console app:content-api:doc` (paste its output here after a mapping change).
Types `number`, `int`, `date`, `json` (any array or object), `ref` (one id), `refs` (list of ids) come from the Doctrine mapping.
`createdBy`/`modifiedBy` are filled with the API user. Visitor requests, prospects and clients are personal data: never copy them
outside the application, and `app:purge` still deletes old requests.

### `contact`: table `contact`
Visitor requests from the contact form (admin: Contacts). Personal data. Required to create: `email`.

| Field | Column | Type | Notes |
|---|---|---|---|
| `name` | `name` | string (255) |  |
| `email` | `email` | string (255) |  |
| `subject` | `subject` | string (255) |  |
| `message` | `message` | text |  |
| `budget` | `budget` | string (20) |  |
| `timeline` | `timeline` | string (20) |  |
| `attribution` | `attribution` | json |  |
| `createdAt` | `created_at` | datetime | read-only |
| `updatedAt` | `updated_at` | datetime | read-only |

### `meeting`: table `contact`
Meeting requests from a service page (admin: Meetings). Personal data. Required to create: `email`.

| Field | Column | Type | Notes |
|---|---|---|---|
| `name` | `name` | string (255) |  |
| `email` | `email` | string (255) |  |
| `subject` | `subject` | string (255) |  |
| `message` | `message` | text |  |
| `budget` | `budget` | string (20) |  |
| `timeline` | `timeline` | string (20) |  |
| `attribution` | `attribution` | json |  |
| `createdAt` | `created_at` | datetime | read-only |
| `updatedAt` | `updated_at` | datetime | read-only |
| `dates` | `dates` | json |  |
| `confirmDate` | `confirm_date` | datetime |  |
| `notes` | `notes` | json |  |
| `prospect` | `prospect_id` | ref | id(s) of `prospect` or `client` |
| `service` | `service_id` | ref | id(s) of `service` |

### `prospect`: table `prospect`
Prospects (admin: Prospects). Personal data. Required to create: `username`.

| Field | Column | Type | Notes |
|---|---|---|---|
| `username` | `username` | string (255) |  |
| `email` | `email` | string (255) |  |
| `description` | `description` | text |  |
| `address` | `address` | string (255) |  |
| `taxId` | `tax_id` | string (50) |  |
| `language` | `language` | string (5) |  |
| `createdAt` | `created_at` | datetime | read-only |
| `updatedAt` | `updated_at` | datetime | read-only |
| `meetings` | (on the other table) | refs | id(s) of `meeting`, read-only |
| `services` | `table prospect_service` | refs | id(s) of `service` |
| `quotes` | (on the other table) | refs | id(s) of `quote` or `invoice` or `credit_note`, read-only |
| `people` | (on the other table) | refs | id(s) of `contact_person`, read-only |
| `createdBy` | `created_by_id` | ref | id(s) of `user`, read-only |
| `modifiedBy` | `modified_by_id` | ref | id(s) of `user`, read-only |

### `client`: table `prospect`
Clients (admin: Clients). Personal data. Required to create: `username`.

| Field | Column | Type | Notes |
|---|---|---|---|
| `username` | `username` | string (255) |  |
| `email` | `email` | string (255) |  |
| `description` | `description` | text |  |
| `address` | `address` | string (255) |  |
| `taxId` | `tax_id` | string (50) |  |
| `language` | `language` | string (5) |  |
| `createdAt` | `created_at` | datetime | read-only |
| `updatedAt` | `updated_at` | datetime | read-only |
| `code` | `code` | string | read-only |
| `meetings` | (on the other table) | refs | id(s) of `meeting`, read-only |
| `services` | `table prospect_service` | refs | id(s) of `service` |
| `quotes` | (on the other table) | refs | id(s) of `quote` or `invoice` or `credit_note`, read-only |
| `people` | (on the other table) | refs | id(s) of `contact_person`, read-only |
| `createdBy` | `created_by_id` | ref | id(s) of `user`, read-only |
| `modifiedBy` | `modified_by_id` | ref | id(s) of `user`, read-only |

### `contact_person`: table `contact_person`
People to talk to at a client or prospect (shown on its page): prospect (the client or prospect id), name, role, email, phone, main (who documents go to when the client has no email of its own). Personal data. Required to create: `prospect`, `name`.

| Field | Column | Type | Notes |
|---|---|---|---|
| `name` | `name` | string (120) |  |
| `role` | `role` | string (120) |  |
| `email` | `email` | string (180) |  |
| `phone` | `phone` | string (40) |  |
| `main` | `main` | bool |  |
| `createdAt` | `created_at` | datetime | read-only |
| `updatedAt` | `updated_at` | datetime | read-only |
| `prospect` | `prospect_id` | ref | id(s) of `prospect` or `client` |
| `createdBy` | `created_by_id` | ref | id(s) of `user`, read-only |
| `modifiedBy` | `modified_by_id` | ref | id(s) of `user`, read-only |

### `quote`: table `quote`
Quotes (admin: Quotes). Ids are ULIDs.

| Field | Column | Type | Notes |
|---|---|---|---|
| `number` | `number` | int |  |
| `sentAt` | `sent_at` | datetime |  |
| `tva` | `tva` | number |  |
| `amount` | `amount` | number |  |
| `devise` | `devise` | string (255) |  |
| `createdAt` | `created_at` | datetime | read-only |
| `updatedAt` | `updated_at` | datetime | read-only |
| `acceptedAt` | `accepted_at` | datetime |  |
| `prospect` | `prospect_id` | ref | id(s) of `prospect` or `client` |
| `services` | `table quote_service` | refs | id(s) of `service` |
| `lines` | (on the other table) | refs | id(s) of `document_line`, read-only |
| `createdBy` | `created_by_id` | ref | id(s) of `user`, read-only |
| `modifiedBy` | `modified_by_id` | ref | id(s) of `user`, read-only |

### `invoice`: table `quote`
Invoices (admin: Invoices). Ids are ULIDs. Leave stampDuty out: it is filled from the billing settings (0 = none). Seller details are printed from translations, not stored here.

| Field | Column | Type | Notes |
|---|---|---|---|
| `number` | `number` | int |  |
| `sentAt` | `sent_at` | datetime |  |
| `tva` | `tva` | number |  |
| `amount` | `amount` | number |  |
| `devise` | `devise` | string (255) |  |
| `createdAt` | `created_at` | datetime | read-only |
| `updatedAt` | `updated_at` | datetime | read-only |
| `startDate` | `start_date` | date |  |
| `endDate` | `end_date` | date |  |
| `dueDate` | `due_date` | date |  |
| `Paid` | `paid` | bool |  |
| `stampDuty` | `stamp_duty` | number |  |
| `prospect` | `prospect_id` | ref | id(s) of `prospect` or `client` |
| `services` | `table quote_service` | refs | id(s) of `service` |
| `lines` | (on the other table) | refs | id(s) of `document_line`, read-only |
| `createdBy` | `created_by_id` | ref | id(s) of `user`, read-only |
| `modifiedBy` | `modified_by_id` | ref | id(s) of `user`, read-only |
| `signature` | (on the other table) | refs | id(s) of `signature`, read-only |
| `payments` | (on the other table) | refs | id(s) of `payment`, read-only |
| `creditNotes` | (on the other table) | refs | id(s) of `credit_note`, read-only |

### `document_line`: table `document_line`
Lines of quotes and invoices: document (the quote or invoice id), description, quantity, unit, unitPrice before tax, position. Once a document has lines, its amount is their sum (set automatically). Required to create: `document`, `description`.

| Field | Column | Type | Notes |
|---|---|---|---|
| `position` | `position` | int |  |
| `description` | `description` | text |  |
| `quantity` | `quantity` | number |  |
| `unit` | `unit` | string (20) |  |
| `unitPrice` | `unit_price` | number |  |
| `document` | `document_id` | ref | id(s) of `quote` or `invoice` or `credit_note` |
| `product` | `product_id` | ref | id(s) of `product` |

### `expense`: table `expense`
Expenses: supplier invoices and receipts (admin: Expenses). supplier is a supplier id (find or create it first), amount before tax, tva as a rate (0.19), stampDuty the fixed stamp duty (timbre fiscal) if any, date and dueDate as YYYY-MM-DD, paidAt null while unpaid, category one of software, hardware, hosting, services, rent, travel, office, taxes, other. The receipt photo is attached in the admin. Required to create: `supplier`, `date`, `amount`.

| Field | Column | Type | Notes |
|---|---|---|---|
| `reference` | `reference` | string (80) |  |
| `category` | `category` | string (30) |  |
| `date` | `date` | date |  |
| `dueDate` | `due_date` | date |  |
| `amount` | `amount` | number |  |
| `tva` | `tva` | number |  |
| `stampDuty` | `stamp_duty` | number |  |
| `currency` | `currency` | string (3) |  |
| `paidAt` | `paid_at` | date |  |
| `receipt` | `receipt` | string (255) | read-only |
| `notes` | `notes` | text |  |
| `createdAt` | `created_at` | datetime | read-only |
| `updatedAt` | `updated_at` | datetime | read-only |
| `supplier` | `supplier_id` | ref | id(s) of `supplier` |
| `createdBy` | `created_by_id` | ref | id(s) of `user`, read-only |
| `modifiedBy` | `modified_by_id` | ref | id(s) of `user`, read-only |

### `credit_note`: table `quote`
Credit notes (admin: Credit notes): cancel all or part of an invoice. Ids are ULIDs; invoice = the invoice id; lines through document_line. Their total settles the invoice.

| Field | Column | Type | Notes |
|---|---|---|---|
| `number` | `number` | int |  |
| `sentAt` | `sent_at` | datetime |  |
| `tva` | `tva` | number |  |
| `amount` | `amount` | number |  |
| `devise` | `devise` | string (255) |  |
| `createdAt` | `created_at` | datetime | read-only |
| `updatedAt` | `updated_at` | datetime | read-only |
| `reason` | `reason` | text |  |
| `prospect` | `prospect_id` | ref | id(s) of `prospect` or `client` |
| `services` | `table quote_service` | refs | id(s) of `service` |
| `lines` | (on the other table) | refs | id(s) of `document_line`, read-only |
| `createdBy` | `created_by_id` | ref | id(s) of `user`, read-only |
| `modifiedBy` | `modified_by_id` | ref | id(s) of `user`, read-only |
| `invoice` | `credited_invoice_id` | ref | id(s) of `invoice` |

### `payment`: table `payment`
Payments received for invoices (admin: Payments): invoice (id), date, amount with tax, method. The invoice is marked paid once payments and credit notes cover it. Required to create: `invoice`, `date`, `amount`.

| Field | Column | Type | Notes |
|---|---|---|---|
| `date` | `date` | date |  |
| `amount` | `amount` | number |  |
| `method` | `method` | string (20) |  |
| `reference` | `reference` | string (80) |  |
| `notes` | `notes` | text |  |
| `createdAt` | `created_at` | datetime | read-only |
| `updatedAt` | `updated_at` | datetime | read-only |
| `invoice` | `invoice_id` | ref | id(s) of `invoice` |
| `createdBy` | `created_by_id` | ref | id(s) of `user`, read-only |
| `modifiedBy` | `modified_by_id` | ref | id(s) of `user`, read-only |

### `supplier`: table `supplier`
Suppliers (admin: Suppliers): who the company buys from; expenses point to them. Required to create: `name`.

| Field | Column | Type | Notes |
|---|---|---|---|
| `name` | `name` | string (180) |  |
| `email` | `email` | string (180) |  |
| `phone` | `phone` | string (40) |  |
| `taxId` | `tax_id` | string (40) |  |
| `website` | `website` | string (255) |  |
| `address` | `address` | text |  |
| `notes` | `notes` | text |  |
| `createdAt` | `created_at` | datetime | read-only |
| `updatedAt` | `updated_at` | datetime | read-only |
| `expenses` | (on the other table) | refs | id(s) of `expense`, read-only |
| `createdBy` | `created_by_id` | ref | id(s) of `user`, read-only |
| `modifiedBy` | `modified_by_id` | ref | id(s) of `user`, read-only |

### `product`: table `product`
Products and services sold, the price list (admin: Products): unitPrice before tax, tva as a rate. stock is computed from stock movements. Required to create: `name`.

| Field | Column | Type | Notes |
|---|---|---|---|
| `name` | `name` | string (180) |  |
| `sku` | `sku` | string (60) |  |
| `type` | `type` | string (20) |  |
| `description` | `description` | text |  |
| `unit` | `unit` | string (20) |  |
| `unitPrice` | `unit_price` | number |  |
| `purchasePrice` | `purchase_price` | number |  |
| `tva` | `tva` | number |  |
| `stockTracked` | `stock_tracked` | bool |  |
| `stock` | `stock` | number | read-only |
| `stockAlert` | `stock_alert` | number |  |
| `active` | `active` | bool |  |
| `createdAt` | `created_at` | datetime | read-only |
| `updatedAt` | `updated_at` | datetime | read-only |
| `createdBy` | `created_by_id` | ref | id(s) of `user`, read-only |
| `modifiedBy` | `modified_by_id` | ref | id(s) of `user`, read-only |

### `stock_movement`: table `stock_movement`
Stock movements (admin: Stock movements): product (id), date, quantity positive in / negative out, reason. Required to create: `product`, `date`, `quantity`.

| Field | Column | Type | Notes |
|---|---|---|---|
| `date` | `date` | date |  |
| `quantity` | `quantity` | number |  |
| `reason` | `reason` | string (20) |  |
| `reference` | `reference` | string (80) |  |
| `notes` | `notes` | text |  |
| `createdAt` | `created_at` | datetime | read-only |
| `updatedAt` | `updated_at` | datetime | read-only |
| `product` | `product_id` | ref | id(s) of `product` |
| `createdBy` | `created_by_id` | ref | id(s) of `user`, read-only |
| `modifiedBy` | `modified_by_id` | ref | id(s) of `user`, read-only |

### `purchase_order`: table `purchase_order`
Purchase orders (admin: Purchase orders): supplier (id), date and expectedDate as YYYY-MM-DD, tva as a rate, notes printed on the order; lines through purchase_order_line. Leave status to draft, ordered or cancelled: sending, receiving (which adds the products to the stock) and recording the supplier invoice are buttons in the admin. Required to create: `supplier`.

| Field | Column | Type | Notes |
|---|---|---|---|
| `number` | `number` | int |  |
| `status` | `status` | string (20) |  |
| `date` | `date` | date |  |
| `expectedDate` | `expected_date` | date |  |
| `receivedAt` | `received_at` | date | read-only |
| `sentAt` | `sent_at` | datetime | read-only |
| `tva` | `tva` | number |  |
| `currency` | `currency` | string (3) |  |
| `notes` | `notes` | text |  |
| `createdAt` | `created_at` | datetime | read-only |
| `updatedAt` | `updated_at` | datetime | read-only |
| `supplier` | `supplier_id` | ref | id(s) of `supplier` |
| `expense` | `expense_id` | ref | id(s) of `expense` |
| `lines` | (on the other table) | refs | id(s) of `purchase_order_line`, read-only |
| `createdBy` | `created_by_id` | ref | id(s) of `user`, read-only |
| `modifiedBy` | `modified_by_id` | ref | id(s) of `user`, read-only |

### `purchase_order_line`: table `purchase_order_line`
Lines of purchase orders: purchaseOrder (id), product (id) or description, quantity, unit, unitPrice before tax. With a product, an empty description, unit and price are filled from it. Required to create: `purchaseOrder`, `quantity`.

| Field | Column | Type | Notes |
|---|---|---|---|
| `description` | `description` | text |  |
| `quantity` | `quantity` | number |  |
| `received` | `received` | number | read-only |
| `unit` | `unit` | string (20) |  |
| `unitPrice` | `unit_price` | number |  |
| `purchaseOrder` | `purchase_order_id` | ref | id(s) of `purchase_order` |
| `product` | `product_id` | ref | id(s) of `product` |

### `deal`: table `deal`
Deals, the sales pipeline (admin: Deals): prospect, stage, amount before tax, probability in percent, expectedClose. Required to create: `title`.

| Field | Column | Type | Notes |
|---|---|---|---|
| `title` | `title` | string (180) |  |
| `stage` | `stage` | string (20) |  |
| `amount` | `amount` | number |  |
| `currency` | `currency` | string (3) |  |
| `probability` | `probability` | int |  |
| `expectedClose` | `expected_close` | date |  |
| `closedAt` | `closed_at` | datetime | read-only |
| `notes` | `notes` | text |  |
| `createdAt` | `created_at` | datetime | read-only |
| `updatedAt` | `updated_at` | datetime | read-only |
| `prospect` | `prospect_id` | ref | id(s) of `prospect` or `client` |
| `quote` | `quote_id` | ref | id(s) of `quote` |
| `owner` | `owner_id` | ref | id(s) of `user` |
| `createdBy` | `created_by_id` | ref | id(s) of `user`, read-only |
| `modifiedBy` | `modified_by_id` | ref | id(s) of `user`, read-only |

### `task`: table `task`
Tasks and follow-ups (admin: Tasks): call, email, meeting, to-do for a prospect or deal, dueAt, done. Required to create: `title`.

| Field | Column | Type | Notes |
|---|---|---|---|
| `title` | `title` | string (180) |  |
| `type` | `type` | string (20) |  |
| `dueAt` | `due_at` | datetime |  |
| `done` | `done` | bool |  |
| `doneAt` | `done_at` | datetime | read-only |
| `notes` | `notes` | text |  |
| `createdAt` | `created_at` | datetime | read-only |
| `updatedAt` | `updated_at` | datetime | read-only |
| `prospect` | `prospect_id` | ref | id(s) of `prospect` or `client` |
| `deal` | `deal_id` | ref | id(s) of `deal` |
| `assignee` | `assignee_id` | ref | id(s) of `user` |
| `createdBy` | `created_by_id` | ref | id(s) of `user`, read-only |
| `modifiedBy` | `modified_by_id` | ref | id(s) of `user`, read-only |

### `time_entry`: table `time_entry`
Time spent (admin: Time entries): date, hours, description, prospect, billable, hourly rate, invoice once billed. Required to create: `date`, `hours`, `description`.

| Field | Column | Type | Notes |
|---|---|---|---|
| `date` | `date` | date |  |
| `hours` | `hours` | number |  |
| `description` | `description` | text |  |
| `billable` | `billable` | bool |  |
| `rate` | `rate` | number |  |
| `createdAt` | `created_at` | datetime | read-only |
| `updatedAt` | `updated_at` | datetime | read-only |
| `prospect` | `prospect_id` | ref | id(s) of `prospect` or `client` |
| `deal` | `deal_id` | ref | id(s) of `deal` |
| `user` | `user_id` | ref | id(s) of `user` |
| `invoice` | `invoice_id` | ref | id(s) of `invoice` |
| `createdBy` | `created_by_id` | ref | id(s) of `user`, read-only |
| `modifiedBy` | `modified_by_id` | ref | id(s) of `user`, read-only |

### `attachment`: table `attachment` (read-only)
Files kept with a record (contracts, delivery notes, PDFs): recordType is a resource name of this API and recordId its id. Read-only: files are added and opened from the record's page in the admin.

| Field | Column | Type | Notes |
|---|---|---|---|
| `recordType` | `record_type` | string (50) | read-only |
| `recordId` | `record_id` | string (36) | read-only |
| `name` | `name` | string (255) | read-only |
| `mimeType` | `mime_type` | string (100) | read-only |
| `size` | `size` | int | read-only |
| `createdAt` | `created_at` | datetime | read-only |
| `updatedAt` | `updated_at` | datetime | read-only |
| `createdBy` | `created_by_id` | ref | id(s) of `user`, read-only |
| `modifiedBy` | `modified_by_id` | ref | id(s) of `user`, read-only |

### `note`: table `note`
Dated notes on a record (call summaries, what the client asked, reminders for the team), shown on its page in the admin: recordType is a resource name of this API (client, prospect, deal, invoice…), recordId its id, text plain text. Required to create: `recordType`, `recordId`, `text`.

| Field | Column | Type | Notes |
|---|---|---|---|
| `recordType` | `record_type` | string (50) |  |
| `recordId` | `record_id` | string (36) |  |
| `text` | `text` | text |  |
| `createdAt` | `created_at` | datetime | read-only |
| `updatedAt` | `updated_at` | datetime | read-only |
| `createdBy` | `created_by_id` | ref | id(s) of `user`, read-only |
| `modifiedBy` | `modified_by_id` | ref | id(s) of `user`, read-only |

### `signature`: table `signed` (read-only)
Signed invoice links (admin: invoice signature). Ids are ULIDs.

| Field | Column | Type | Notes |
|---|---|---|---|
| `expirationDate` | `expiration_date` | date | read-only |
| `content` | `content` | text | read-only |
| `createdAt` | `created_at` | datetime | read-only |
| `updatedAt` | `updated_at` | datetime | read-only |
| `invoice` | `invoice_id` | ref | id(s) of `invoice`, read-only |
| `createdBy` | `created_by_id` | ref | id(s) of `user`, read-only |
| `modifiedBy` | `modified_by_id` | ref | id(s) of `user`, read-only |

### `notification`: table `notification`
Admin notifications (bell icon in the admin). Required to create: `title`.

| Field | Column | Type | Notes |
|---|---|---|---|
| `title` | `title` | string (255) |  |
| `description` | `description` | text |  |
| `link` | `link` | string (255) |  |
| `isRead` | `is_read` | bool |  |
| `createdAt` | `created_at` | datetime | read-only |
| `updatedAt` | `updated_at` | datetime | read-only |

### `feed_category`: table `feed_category`
News categories of "Mon espace". Required to create: `title`.

| Field | Column | Type | Notes |
|---|---|---|---|
| `title` | `title` | string (255) |  |
| `description` | `description` | string (255) |  |
| `createdAt` | `created_at` | datetime | read-only |
| `updatedAt` | `updated_at` | datetime | read-only |
| `feedProviders` | (on the other table) | refs | id(s) of `feed_provider`, read-only |
| `createdBy` | `created_by_id` | ref | id(s) of `user`, read-only |
| `modifiedBy` | `modified_by_id` | ref | id(s) of `user`, read-only |

### `feed_provider`: table `feed_provider`
RSS sources of "Mon espace". Required to create: `link`.

| Field | Column | Type | Notes |
|---|---|---|---|
| `link` | `link` | string (255) |  |
| `important` | `important` | bool |  |
| `createdAt` | `created_at` | datetime | read-only |
| `updatedAt` | `updated_at` | datetime | read-only |
| `categories` | `table feed_provider_feed_category` | refs | id(s) of `feed_category` |
| `createdBy` | `created_by_id` | ref | id(s) of `user`, read-only |
| `modifiedBy` | `modified_by_id` | ref | id(s) of `user`, read-only |

### `user`: table `user` (read-only)
Admin accounts. Read-only; password and roles are never exposed.

| Field | Column | Type | Notes |
|---|---|---|---|
| `username` | `username` | string (180) | read-only |
| `email` | `email` | string (255) | read-only |
| `isConfirmed` | `is_confirmed` | bool | read-only |
| `isActive` | `is_active` | bool | read-only |
| `createdAt` | `created_at` | datetime | read-only |
| `updatedAt` | `updated_at` | datetime | read-only |
| `createdBy` | `created_by_id` | ref | id(s) of `user`, read-only |
| `modifiedBy` | `modified_by_id` | ref | id(s) of `user`, read-only |

## 5. Procedure for Claude

When asked to read or change data through the API:

1. Read the token from `.env.local` (`PROD_CONTENT_API_TOKEN`) into a shell variable; never print it, never put it in a file, a commit or a message.
2. `GET` the item(s) first. For a new item, `GET` the list to avoid duplicates.
3. Show the user what will change (old → new, per language), and write every language of the site (`locales` in `GET /api/content`) unless told otherwise (follow `translations/` style: French default, Arabic right-to-left, no phone, email or address in public content). Don't repeat personal data in messages beyond what the task needs.
4. Write only after the user agreed to that change, with `PATCH` (only the fields that change) or `POST`.
5. Check the response, then open the `url` (or the page listed above) and confirm the change is visible.
6. Report what changed, with the ids. Nothing to commit: the data lives in the production database.

Example (Git Bash):
```bash
TOKEN=$(grep '^PROD_CONTENT_API_TOKEN=' .env.local | cut -d= -f2-)
curl -s -H "Authorization: Bearer $TOKEN" https://your-site.example/api/content/service/3
curl -s -X PATCH -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
     -d '{"title": {"en": "Microsoft Solutions"}}' https://your-site.example/api/content/service/3
```

## 6. Adding a resource or a field

A new column of a business entity appears by itself: regenerate section 4. A new entity: add it to `ContentResources::MAPPED`
(or, for public content, to `content()` with section 3 by hand, and make it implement `App\Entity\PublicContent`), and to the test.
A module adds its resources with an `App\Api\ApiResourceProvider` (the full site's: `App\Api\SiteResources`).
A field that must never be exposed goes in `ContentResources::HIDDEN`.
