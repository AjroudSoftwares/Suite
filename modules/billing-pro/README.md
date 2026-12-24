# Billing pro (Enterprise)

Billing extras on top of Community billing (quotes, invoices, numbering, printing, sending by email with a signed link). Today: **online quote acceptance**, **automatic payment reminders**, **quote follow-up** and **invoicing the time spent** (recurring invoices and payments are Community, in the core) (docs/10-editions-plan.md §3).

## What it adds

| Piece | Class / file |
|---|---|
| "Accept the quote" on a quote opened by its client (emailed link or client space) | `src/EventListener/AcceptButton.php`, listens to core `App\Event\DocumentPageEvent` |
| Accept endpoint `POST /{_locale}/document/{id}/accept` (route `quote_accept`), signed URL = credential, valid 1 day, returns to the page it came from | `src/Controller/AcceptanceController.php` |
| Records the acceptance once, admin notification + email to `OWNER_EMAILS` | `src/QuoteAcceptance.php` |
| Automatic payment reminders, opt-in (Paramètres → Payment reminders, route `billing_reminders`): on each `TickEvent`, a sent unpaid invoice N days past due (steps, default 7, 21, 45; each step valid 7 days) is sent again with the core reminder wording, once per step | `src/PaymentReminders.php`, `src/Controller/RemindersController.php`, `src/Entity/`, `migrations/` (tables `billing_reminder`, `billing_reminder_settings`) |
| Quote follow-up, opt-in (same page, `quoteFollowUp` days in `billing_reminder_settings`): on each `TickEvent`, a sent quote neither accepted nor expired, sent N days ago (window 7 days), is sent again once with the core `follow_up` email text; recorded in `billing_quote_follow_up`. An expired quote shows no accept button and cannot be accepted | `src/QuoteFollowUps.php`, `src/Entity/QuoteFollowUp.php`, `src/EventListener/AcceptButton.php` |
| "Invoice the time" on the selected time entries (batch) or on a client (all their unbilled time): one draft invoice per client, a line per entry (hours × hourly rate), VAT rate and currency of the client's latest invoice, due in 30 days. Entries get their `invoice`, so they are billed once; deleting the invoice frees them (`ON DELETE SET NULL`) | `src/TimeInvoicing.php`, `src/Admin/` |

Without this module the quote page is read-only (Community): `DocumentPageEvent` has no listener and the template shows no button.

## What it needs from the app

- Core: `App\Entity\Quote` (`acceptedAt`), `App\Service\Billing\DocumentSender` and `App\Event\TickEvent` (reminders), `App\Entity\Notification`, `App\Entity\TimeEntry`, `App\Event\TimeBillingEvent` (another module refuses an entry: `mcp`, while an AI's entry awaits review), `App\Event\DocumentPageEvent`, the accept form in `templates/admin/documents/document.html.twig` (texts `document.accept_quote`, `document.accept_confirm`), env `OWNER_EMAILS`, admin route `ajroud_admin_quote_edit`.
- The accept route stays out of `PublicCacheSubscriber`.

## Tests

`modules/billing-pro/tests/QuoteAcceptanceTest.php` (emailed link), `PaymentRemindersTest.php`, `QuoteFollowUpsTest.php`, `TimeInvoicingTest.php`; the client-space case is in `modules/portal/tests/PortalTest.php`.
