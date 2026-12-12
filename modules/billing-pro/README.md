# Billing pro (Enterprise)

Billing extras on top of Community billing (quotes, invoices, numbering, printing, sending by email with a signed link). Today: **online quote acceptance**. Planned here: reminders, recurring invoices, payments (docs/10-editions-plan.md §3).

## What it adds

| Piece | Class / file |
|---|---|
| "Accept the quote" on a quote opened by its client (emailed link or client space) | `src/EventListener/AcceptButton.php`, listens to core `App\Event\DocumentPageEvent` |
| Accept endpoint `POST /{_locale}/document/{id}/accept` (route `quote_accept`), signed URL = credential, valid 1 day, returns to the page it came from | `src/Controller/AcceptanceController.php` |
| Records the acceptance once, admin notification + email to `OWNER_EMAILS` | `src/QuoteAcceptance.php` |

Without this module the quote page is read-only (Community): `DocumentPageEvent` has no listener and the template shows no button.

## What it needs from the app

- Core: `App\Entity\Quote` (`acceptedAt`), `App\Entity\Notification`, `App\Event\DocumentPageEvent`, the accept form in `templates/admin/documents/document.html.twig` (texts `document.accept_quote`, `document.accept_confirm`), env `OWNER_EMAILS`, admin route `ajroud_admin_quote_edit`.
- The accept route stays out of `PublicCacheSubscriber`.

## Tests

`modules/billing-pro/tests/QuoteAcceptanceTest.php` (emailed link); the client-space case is in `modules/portal/tests/PortalTest.php`.
