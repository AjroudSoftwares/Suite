# Portal (Enterprise)

Client space at `/{_locale}/portal`: a client (`App\Entity\Client`) logs in with their email, sees their quotes and invoices, opens and prints them. With [billing-pro](../billing-pro/README.md), they also accept a quote there. Admins send the first access from the client admin ("Invite").

## What it adds

| Piece | Class / file |
|---|---|
| Pages: login, logout, list, document (dispatches `App\Event\DocumentPageEvent`), set password, forgotten password | `src/Controller/PortalController.php` (routes `portal_*`) |
| Signed "set your password" links, no stored token | `src/PortalLinks.php` |
| "Invite" button on the client admin | `src/Admin/ClientPortalExtension.php` (`#[AsAdminExtension(ClientAdmin::class)]`) |
| Pages | `templates/*.html.twig` (`@Portal/…`) |
| Texts | `translations/messages.<language>.yml` (`portal.*`, `admin.action.invite*`) |

## What it needs from the app

- `config/packages/security.yaml`: the `portal` firewall (provider `client_provider` on `App\Entity\Client`, `form_login` on `portal_login`) and the `access_control` lines for `^/(fr|en|ar)/portal`.
- Core: `App\Entity\Client`, `Quote`/`Invoice` (`AbstractQuote`), `App\Backoffice\EmailLocale`, `templates/admin/documents/document.html.twig`, `templates/main/email/email.html.twig`.
- Its routes stay out of `PublicCacheSubscriber` (session, never cached).

## Tests

`modules/portal/tests/PortalTest.php`: invitation from the admin (and its language), password link, login, documents, quote acceptance (needs billing-pro), forgotten password.
