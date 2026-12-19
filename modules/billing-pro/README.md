# Billing pro (Enterprise)

Billing extras on top of Community billing (quotes, invoices, numbering, printing, sending by email with a signed link). Today: **online quote acceptance** and **automatic payment reminders** (recurring invoices and payments are Community, in the core) (docs/10-editions-plan.md §3).

## What it adds

| Piece | Class / file |
|---|---|
| "Accept the quote" on a quote opened by its client (emailed link or client space) | `src/EventListener/AcceptButton.php`, listens to core `App\Event\DocumentPageEvent` |
| Accept endpoint `POST /{_locale}/document/{id}/accept` (route `quote_accept`), signed URL = credential, valid 1 day, returns to the page it came from | `src/Controller/AcceptanceController.php` |
| Records the acceptance once, admin notification + email to `OWNER_EMAILS` | `src/QuoteAcceptance.php` |
| Automatic payment reminders, opt-in (Paramètres → Payment reminders, route `billing_reminders`): on each `TickEvent`, a sent unpaid invoice N days past due (steps, default 7, 21, 45; each step valid 7 days) is sent again with the core reminder wording, once per step | `src/PaymentReminders.php`, `src/Controller/RemindersController.php`, `src/Entity/`, `migrations/` (tables `billing_reminder`, `billing_reminder_settings`) |

Without this module the quote page is read-only (Community): `DocumentPageEvent` has no listener and the template shows no button.

## What it needs from the app

- Core: `App\Entity\Quote` (`acceptedAt`), `App\Service\Billing\DocumentSender` and `App\Event\TickEvent` (reminders), `App\Entity\Notification`, `App\Event\DocumentPageEvent`, the accept form in `templates/admin/documents/document.html.twig` (texts `document.accept_quote`, `document.accept_confirm`), env `OWNER_EMAILS`, admin route `ajroud_admin_quote_edit`.
- The accept route stays out of `PublicCacheSubscriber`.

## Tests

`modules/billing-pro/tests/QuoteAcceptanceTest.php` (emailed link), `PaymentRemindersTest.php`; the client-space case is in `modules/portal/tests/PortalTest.php`.
