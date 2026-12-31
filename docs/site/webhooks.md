---
title: Webhooks
nav_order: 9
description: Get a signed HTTP call each time a client, deal, quote, invoice or product changes in Ajroud Suite.
---

# Webhooks

Enterprise, module `connectors`. **Paramètres → Webhooks** calls an address of yours each time a record is created, changed or deleted: in the admin, by a visitor, an import, a connector or the API. Use it with Zapier, Make, n8n or your own code.

## What you receive

A `POST` with JSON:

```json
{"event": "client.updated", "id": "42", "delivery": "1337", "data": {"id": 42, "username": "Acme", "email": "info@acme.example"}}
```

- `event`: the kind of record and what happened, `created`, `updated` or `deleted`. The test button sends `ping`.
- `data`: the record as the data API shows it, at the time of the call. `null` for a deletion or a test.
- Several changes to the same record in a row can make one call.

Kinds: contact, meeting, prospect, client, deal, task, quote, invoice, credit_note, payment, product, supplier.

## Check the signature

The secret is shown once, when you save the webhook. The header `X-Suite-Signature` is `t=<time>,v1=<signature>`: the HMAC-SHA256 of the time, a dot and the raw body.

```php
preg_match('/^t=(\d+),v1=(\w+)$/', $_SERVER['HTTP_X_SUITE_SIGNATURE'] ?? '', $m) || exit(http_response_code(400));
$body = file_get_contents('php://input');
$valid = hash_equals(hash_hmac('sha256', $m[1] . '.' . $body, $secret), $m[2]) && abs(time() - (int) $m[1]) < 300;
```

## Answers and retries

Answer with any 2xx status within 5 seconds, and do the work afterwards. Anything else, a redirect included, is tried again after 1, 2, 4, 8, 16 and 32 hours, then given up. The same call may arrive twice: `delivery` stays the same. The address must use HTTPS, except on a private network.
