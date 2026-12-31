# Shop (Enterprise)

Products shown on the public site, and order requests that arrive as quotes. Plan: docs/16 §4. For users: docs/community/site/shop.md.

| What | Where |
|---|---|
| Shop in the admin (Stock → Shop): a product, with a public title, category, description (translated), image, order | `src/Backoffice/ShopItemAdmin.php`, table `shop_item` |
| Pages `/{locale}/shop`, `/{locale}/shop/{id}-{slug}`, `/{locale}/shop/cart`; menu link and sitemap once something is published | `src/Controller/ShopController.php`, `src/Catalogue.php`, `src/ShopLinks.php` |
| Cart: `{item id: quantity}` in the browser (`localStorage`); names and prices are read from the server | `assets/shop.js` |
| Order request: Turnstile, then a prospect (matched by email), a draft quote per VAT rate, a note, a notification, two emails | `src/OrderTaker.php` |
| Data API and *Tout exporter*: `shop_item` | `src/Catalogue.php` |

- Prices, VAT, unit and stock are the product's, never copied. Shown with tax, in the main currency; a price of 0 is "on request".
- Pages are cached for everyone: nothing may depend on the visitor. A changed product empties the cache (`Product` is `PublicContent`).
- No payment, no stock reservation: the owner checks the quote and sends it.
- The site's design comes from `base.html.twig`; `assets/shop.css` only uses its tokens.
