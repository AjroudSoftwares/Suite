---
title: Data API
nav_order: 6
description: Read and write Ajroud Suite data over HTTP with a token, from scripts, other tools or AI agents.
---

# Data API

Every resource of the suite can be read over HTTP. This covers the service catalogue, requests, prospects, clients, quotes, invoices and their lines, credit notes, payments, suppliers, purchase orders, expenses, products, stock, deals, tasks, time and the list of attached files. Writing needs the Enterprise `mcp` module. In Community, writes answer 403.

## Access

Set two environment variables:

- `CONTENT_API_TOKEN`: random, 32+ characters, e.g. `openssl rand -hex 32`;
- `CONTENT_API_USER`: the admin the scripts act as, recorded as author.

If either is empty, every call answers 401. The token reads personal and financial data, so keep it like the admin password. AI apps connect with OAuth instead (see Connect your AI), within the permissions set in the admin.

```bash
curl -H "Authorization: Bearer $CONTENT_API_TOKEN" https://your-site.example/api/content
```

Rate limits: 300 requests a minute per token and 60 per IP address without one, by default. Change them with `API_RATE_LIMIT` and `API_RATE_LIMIT_ANONYMOUS` (`0` turns a limit off). Past the limit the API answers 429 with a `Retry-After` header.

## Calls

| Call | What |
|---|---|
| `GET /api/content` | every resource, its fields (type, required, read-only, translated, choices) and whether this install can write |
| `GET /api/content/{resource}?limit=&offset=` | a page of records |
| `GET /api/content/{resource}/{id}` | one record |
| `POST /api/content/{resource}` | create (JSON body, Enterprise) |
| `PATCH /api/content/{resource}/{id}` | change the fields given (Enterprise) |

Nothing is deleted through the API: hide a record with `disabled`, or unpublish it with `publishedAt: null`. Relations are ids (an expense's `supplier`, a line's `document`). Translated fields are objects: `{"fr": "…", "en": "…", "ar": "…"}`. Amounts are before tax, and VAT is a rate (`0.19`). Some values are computed and read-only:

- a document's amount is the sum of its lines;
- a product's stock is the sum of its movements;
- an invoice is marked paid once its payments and credit notes cover it.

```bash
curl -X POST -H "Authorization: Bearer $CONTENT_API_TOKEN" -H 'Content-Type: application/json' \
  -d '{"supplier": 3, "reference": "FT-2026-1201", "date": "2026-12-01", "amount": 120, "tva": 0.19, "category": "hosting"}' \
  https://your-site.example/api/content/expense
```

Every write is logged (Paramètres → Logs). Writes made by AI apps also await review.

The full reference, with every resource and field, is [docs/08-content-api.md](https://github.com/AjroudSoftwares/Suite/blob/main/docs/08-content-api.md) in the repository.

## MCP

With the `mcp` module, the same API is an MCP server at `POST /api/content/_mcp`, under the same token or OAuth. Each tool call is a request to the API above, so the same rules apply. See Connect your AI.
