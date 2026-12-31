# Connectors (Enterprise)

Clients, prospects, suppliers, products and deals read from another system, on demand, every hour or every night. Connectors only read: nothing is written over there. Community keeps file imports and their ready-made profiles (docs/community/site/import-export.md).

| System | Data | State |
|---|---|---|
| Odoo | clients, prospects, suppliers, products, deals | tried on Odoo 19: JSON-2 API with an API key, and the older JSON-RPC (Odoo 18 and earlier, or a password). Odoo Online opens its API only in the Custom plan |
| WooCommerce | clients, products (not their variations) | beta |
| ServiceNow | clients, suppliers (`core_company`) | beta |
| SAP Business One | clients, prospects, suppliers, products (Service Layer, OData 4) | beta |

Beta: written from the vendor's documentation and tested with sample answers, not yet on a live system. The admin says so.

## What it adds

| Piece | Class / file |
|---|---|
| Paramètres → Connectors: connections, test, preview, synchronise, history | `src/Controller/ConnectorsController.php`, `src/ConnectorsMenuListener.php`, `templates/` |
| The systems | `src/Connector.php` (interface), `src/Connector/` |
| The run: 100 records at a time go to the bundle's `ImportRunner`, each part in one transaction with its links, recorded in each list's import history (undo there) | `src/Synchronizer.php` |
| Which record is which over there | `src/Links.php`, table `connectors_link` |
| Run history (50 per connection) and one run at a time | `src/SyncRuns.php`, table `connectors_run` |
| After the page is sent, or at the hourly tick | `src/Scheduler.php` (`App\Event\TickEvent`) |
| Webhooks (Paramètres → Webhooks): signed calls when records change, noted in the change's own transaction, sent after the response or at the tick, tried again 6 times (docs/community/site/webhooks.md) | `src/Webhook/`, `src/Controller/WebhooksController.php`, tables `connectors_webhook`, `connectors_webhook_delivery` (`migrations/Version20261231100000.php`) |
| Tables `connectors_connection`, `connectors_link`, `connectors_run` | `migrations/Version20261230120000.php` (until then the page says so and the tick skips) |

## Rules

- The first time, a record already here is recognised by its email (products: reference). After that its id over there is what counts, so it can be renamed on both sides.
- By default existing records are left alone; "update" changes them, and an empty value never erases one.
- A record deleted here is not brought back, except by "Read everything again". Clients merged here stay merged (`App\Event\ClientsMergedEvent`).
- After a complete run, the next one asks only for what changed since, where the system can tell (Odoo, WooCommerce products, ServiceNow). A refused record is listed with the reason; once fixed, "Read everything again" fetches it if it did not change over there.
- Passwords and keys are encrypted with a key derived from `APP_SECRET`, never shown again, never sent to another address than the one they were typed for. HTTPS is required outside a private network, redirects are not followed.

## Add a system

Implement `AjroudSuite\Connectors\Connector` in any registered service: it appears in the list. Yield arrays of `Datasets::COLUMNS` plus `id`; use `Http` for the calls, so the security rules and error messages are the same. Texts: `connectors.setting.<name>` and `connectors.secret.<connector>`.

`tests/OdooLiveTest.php` runs against a real Odoo when `ODOO_TEST_URL` (with `_DATABASE`, `_USER`, `_SECRET`) is set.
