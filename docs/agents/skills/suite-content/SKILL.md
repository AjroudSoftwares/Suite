---
name: suite-content
description: Read or change the site's data through the Ajroud Suite data API: services, articles, projects, announcements, and business data (requests, meetings, prospects, clients, quotes, invoices). Use when the user asks to add, translate, rewrite, hide, publish or look up something on their site.
---

# Change content through the data API

Fields and rules: `docs/08-content-api.md` (or `GET /api/content`, which lists every resource with its fields).

1. `SITE=$(grep '^SUITE_URL=' .env.local | cut -d= -f2-)`, `TOKEN=$(grep '^SUITE_API_TOKEN=' .env.local | cut -d= -f2-)`. If either is missing, explain how to set them (suite-install skill, "Agents"). Never print the token.
2. `GET $SITE/api/content` once: if `writable` is false (Community edition, read-only API), read through the API and make the changes in the admin (`$SITE/admin`), or tell the user that writes need the Enterprise edition.
3. Read first: `curl -s -H "Authorization: Bearer $TOKEN" "$SITE/api/content/<resource>[/<id>]"`.
4. Show the planned change (old → new, per language; every language of the site, `locales` in `GET /api/content`, unless told otherwise) and wait for the user's agreement.
5. Write the JSON body to a temporary file, then `PATCH` (only changed fields) or `POST` with `--data-binary @file -H 'Content-Type: application/json'`. Translated fields are `{"fr": …, "en": …, "ar": …}`.
6. Check the answer (4xx messages say which field is wrong), then open the public page and confirm the new text is there.
7. Report ids and changes.

Nothing can be deleted: hide with `disabled: true`, unpublish with `publishedAt: null`. Requests, clients and invoices are personal and financial data: show only what the user asked for.
If the Enterprise `mcp` module is installed, the same can be done with MCP tools (`claude mcp add --transport http suite "$SITE/api/content/_mcp" --header "Authorization: Bearer $TOKEN"`).
