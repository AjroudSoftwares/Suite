# MCP server and data API writes (Enterprise)

Lets AI agents (Claude, ChatGPT, Microsoft Copilot Studio, VS Code, Codex, Gemini CLI, Cursor, any [Model Context Protocol](https://modelcontextprotocol.io) client) read and change the install's data: website content, requests, prospects, clients, quotes, invoices. The module also unlocks writing through the data API itself (`POST`/`PATCH`, read-only in the Community edition: `ApiWrites` provides `App\Api\ContentApiWrites`). The MCP server is a thin layer over the data API ([docs/08-content-api.md](../../docs/08-content-api.md)): same token, same resources, same validation, same write log.

The generic half lives in the admin bundle's MCP module (MIT, [how-to](../../packages/admin-bundle/docs/how-to/connect-ai-apps.md)): the protocol, the OAuth login, the permissions page and the activity log. This module turns it on (`McpBundle::prependExtension()`) and adds what is specific to the Suite: the data API's tools (`McpTools`, `McpOps`), the prompts (`McpPrompts`), the permission table by API resource (`ResourceSubjects`) and the review of AI changes (`AgentReviews`, `ReviewSection`). The bundle's own tools, made from the admins, stay off here (`admin_tools: false`).

## Endpoint

`POST /api/content/_mcp`, Streamable HTTP transport (JSON answers, no streaming, no session), protocol versions 2026-07-28, 2025-11-25, 2025-06-18 and 2025-03-26. Arguments are checked against each tool's schema: an unknown argument or a wrong type is refused with what is accepted.
Authentication: `Authorization: Bearer <CONTENT_API_TOKEN>`. Set the env vars `CONTENT_API_TOKEN` (random, 32+ characters, e.g. `openssl rand -hex 32`) and `CONTENT_API_USER` (the admin username the agent acts as, recorded as author of each change). Either one empty = every call answers 401. The token reads personal and financial data: keep it like the admin password.

## Tools

| Tool | Data API call | Writes |
|---|---|---|
| `list_resources` | `GET /api/content` (resources, fields, types) | no |
| `list_items` {resource, limit, offset} | `GET /api/content/{resource}` | no |
| `get_item` {resource, id} | `GET /api/content/{resource}/{id}` | no |
| `create_item` {resource, data} | `POST /api/content/{resource}` | yes |
| `create_items` {resource, items} | `POST /api/content/{resource}` per item (up to 50; each validated and saved on its own, results per item) | yes |
| `update_item` {resource, id, data} | `PATCH /api/content/{resource}/{id}` | yes |
| `find_anomalies` {checks} | `GET /api/content/_anomalies?checks=…` (module route, same firewall) | no |
| `describe_import` {admin} | `GET /api/content/_import/{admin}` (module route): importable fields with labels, types and key fields, lines, modes, rules, profiles and presets | no |
| `check_import` {admin, header, rows, settings or profile} | `POST /api/content/_import/{admin}/check`: dry run of the admin import (rolled back), counts and problems per line; settings guessed from the header when none | no |
| `build_import_profile` {admin, name, settings} | `PUT /api/content/_import/{admin}/profiles/{name}`: saves an import profile a person runs on the import page | profile only |
| `run_import` {admin, header, rows, settings or profile, file} | `POST /api/content/_import/{admin}/run`: up to 2,000 rows through the admin's forms, recorded in the import history (undo) | yes |
| `site_health` | `GET /health` | no |

The import tools (`Controller/ImportApiController.php`) reach an admin only if the agent may read (describe, check) or change (profile, run) the data API resource of the same entity. An agent's `run_import` creates new records only (mode create or skip): each one is sent to the review queue (`ContentWrittenEvent`), so rejecting it deletes it; changes to existing records stay with `update_item`, reviewed field by field.

Nothing can be deleted (hide with `disabled`, unpublish with `publishedAt: null`). The server's instructions tell the agent to show a change before writing it.

`find_anomalies` runs deterministic checks (`Anomalies::CHECKS`), so the agent explains findings but never invents them: duplicate invoices (same client and amount within 31 days), duplicate expenses (same supplier and reference, or amount within 7 days), amounts over 3 times a client's or supplier's median, overdue invoices and expenses, gaps in invoice numbers, quotes or invoices without amount or client, VAT rates other than 0/7/13/19 %, inconsistent dates, expenses without receipt, payments above an invoice's total, products below their stock alert, open deals past their closing date, overdue tasks, billable time over 30 days old on no invoice, AI changes awaiting review for over 7 days. An agent gets only the checks over resources it may read (the others are listed as `skipped`). Each finding has a severity and the record's admin URL.

## Operations tools (off by default)

To automate an install (deploy follow-ups, maintenance), `SUITE_MCP_OPS=1` adds four tools. They are listed only for `CONTENT_API_TOKEN`: AI apps connected with OAuth never see them, and a public demo (`SUITE_DEMO=1`) never has them.

| Tool | Does |
|---|---|
| `ops_migrations` | pending migrations, and the ones always skipped (`MigrateCommand::SKIP`) |
| `ops_migrate` {dryRun} | `app:migrate`: backup, then the pending migrations one at a time, as the web server's user |
| `ops_commands` | the console commands it may run, with their description |
| `ops_run` {command, arguments} | one allowed `bin/console` command in its own PHP process: no shell, 200 s at most, exit code and the last 20,000 characters of output |

`SUITE_MCP_OPS_COMMANDS` sets the allow-list (comma-separated patterns, `*` as a wildcard; empty = `McpOps::DEFAULT_COMMANDS`: `app:*`, `suite:*`, cache, messenger stats and failed messages, `about`, `debug:router`, `lint:*`). Some commands are refused whatever the list says (`McpOps::DENIED`): they bypass `app:migrate`, change the schema, run raw SQL, read secrets or reset data. Arbitrary PHP code or shell commands are not supported. Each call is logged (`MCP ops: …`, with the token's admin). Examples: `app:migrate --dry-run`, `app:exchange:export invoice Accountant --output=-` (a saved export profile, printed), `app:export var/suite-export.zip`, `cache:pool:clear cache.app`.

## Prompts

Ready-made jobs (`McpPrompts`, MCP `prompts/list` / `prompts/get`): Claude shows them in the connector's menu; in apps without MCP prompts, the user just asks. Each one is a brief that works through the tools, so its writes await review like any other.

| Prompt | Arguments | What the AI does |
|---|---|---|
| `scan_expense` | – | reads attached receipts or supplier invoices (photo, screenshot, PDF), finds or creates the supplier, checks duplicates, creates expenses |
| `record_payments` | – | reads a bank statement (screenshot, PDF, CSV), matches incoming transfers to open invoices, records payments |
| `pipeline_review` | – | open deals by stage, weighted forecast, stuck deals, next steps as tasks |
| `plan_follow_ups` | context | turns a meeting note, an email or the overdue items into tasks |
| `scan_to_document` | kind | turns a purchase order, brief, email or photo of notes into a quote or invoice with lines |
| `draft_quote` | brief, client | prices a quote from our services and similar past quotes |
| `edit_document` | document, change | applies a change to a quote or invoice and its lines (before → after in the review) |
| `find_anomalies` | focus | runs the checks, verifies each record, proposes fixes |
| `month_review` | month | invoiced, paid, unpaid, expenses by category, margin, quotes won, actions (read-only) |
| `follow_up_unpaid` | – | reminder emails per overdue invoice, in the client's language (drafts only) |
| `import_data` | resource | maps a CSV or Excel sheet with `describe_import`, dry-runs it with `check_import`, imports with `run_import` after your OK, offers to save the mapping as a profile |
| `qualify_leads` | – | ranks new contact and meeting requests, proposes prospects, drafts replies |
| `vat_summary` | period | VAT collected minus VAT paid, by rate, for the accountant (read-only) |
| `invoice_time` | client | billable hours not invoiced yet become one draft invoice per client, a line per entry, each entry linked to its invoice |
| `translate_content` | resource | fills the texts of services, articles, projects missing in one of the site's languages |

## Connect an AI app with OAuth

The install is its own OAuth 2.1 authorization server, so an app connects with the MCP address alone, no token to copy:

1. Paramètres → **AI agents** (`/admin/settings/agents`): choose what agents may do with each resource (*No access*, *Read*, *Read and change*; default: no access). It applies at once to every connected app. Read-only resources (admin accounts, signatures) never go above *Read*.
2. In Claude (web, desktop, mobile): Settings → Connectors → Add custom connector, paste `https://your-site.example/api/content/_mcp`. Claude Code: `claude mcp add --transport http suite https://your-site.example/api/content/_mcp`. The other apps (ChatGPT, Copilot Studio, VS Code, Codex, Gemini CLI, Cursor): docs/community/site/connect-ai.md.
3. The app opens the site's consent page (`/oauth/authorize`): log in as an admin, check the app name and where it sends you back, *Approve*.
4. The agent then acts as that admin (author of its changes), within the permissions. Revoke a connection on the same settings page.

How it works, for reviewers:

| Step | Endpoint | Notes |
|---|---|---|
| Discovery | 401 from `/api/content/*` with `WWW-Authenticate: Bearer resource_metadata=…`; `/.well-known/oauth-protected-resource/api/content/_mcp` (RFC 9728); `/.well-known/oauth-authorization-server` (RFC 8414) | the metadata announces both ways of identifying an app |
| Identification | A metadata document (the app's `client_id` is an https address, as Claude does), or `POST /oauth/register` (RFC 7591) | Registration is open and grants nothing. Up to 10 redirect URIs: https, http on localhost, or a known desktop app's scheme (`ajroud_admin.mcp.redirect_schemes`: Cursor, VS Code). Apps nobody approved within a day are deleted |
| Consent | `GET/POST /oauth/authorize` | `ROLE_ADMIN`, CSRF, exact redirect URI match (only the port of a loopback address may differ, RFC 8252: VS Code and Codex pick a free one at login), PKCE S256 required, code valid 5 minutes, once |
| Tokens | `POST /oauth/token` | `authorization_code` and `refresh_token`. Access token 1 hour, refresh token 30 days, both replaced at each refresh; a code or refresh token used twice closes the connection. Bound to this site's address. Only SHA-256 hashes are stored (`mcp_grant`) |
| Revocation | `POST /oauth/revoke` (RFC 7009), or *Revoke* in the admin | |

The core only knows the interface `App\Api\AgentAccess` (`AgentTokens` implements it): `ContentApiAuthenticator` accepts the agents' tokens besides `CONTENT_API_TOKEN` and `ContentApiController` checks the permissions, so the REST API and the MCP tools apply the same limits. `CONTENT_API_TOKEN` itself is not limited by the permissions (scripts, the owner's Claude Code). Tables `mcp_client`, `mcp_grant`, `mcp_permission`: migration `Version20261213120000`; `mcp_call` (activity log, 90 days, names only), `admin_change` (unused here) and new columns: `Version20261230090000`. Run the latter **before** deploying the code that needs it: until it has run, connected apps get `503` (they keep their login) and only `CONTENT_API_TOKEN` works.

## AI changes are reviewed

What an agent connected with OAuth creates or changes is saved at once but awaits an admin (`AgentReviews`, table `mcp_review`):

- The API answer carries a `note` telling the agent so. Successive edits of a record by agents make one review (first value before, last value after).
- Lists and detail pages of quotes, invoices, lines, prospects, clients, services, articles and projects show an *AI · to review* badge (`ReviewExtension`); the detail page shows the changed fields (before → after) with *Approve* and *Reject*. A quote or invoice also shows the changes of its lines.
- Paramètres → AI agents lists every pending change (the queue), with the same buttons.
- A quote or invoice with pending changes (its own or its lines') cannot be sent (`DocumentSendingEvent`).
- *Reject* undoes the change: an edit gets its previous values back (through the data API, so validation and the write log apply), a creation is deleted.

The core only dispatches `App\Event\ContentWrittenEvent` after each data API write. Writes with `CONTENT_API_TOKEN` (your own scripts) are not reviewed. Migration `Version20261218140000` creates the table; until it runs, agents can only read.

## Connect a client with the token

Claude Code:

```bash
claude mcp add --transport http ajroud-suite https://your-site.example/api/content/_mcp --header "Authorization: Bearer $CONTENT_API_TOKEN"
```

Claude Desktop / other clients (`mcpServers` JSON):

```json
{
  "mcpServers": {
    "ajroud-suite": {
      "type": "http",
      "url": "https://your-site.example/api/content/_mcp",
      "headers": { "Authorization": "Bearer <CONTENT_API_TOKEN>" }
    }
  }
}
```

## How it works

The admin bundle handles the protocol; `McpTools` turns each tool call into a sub-request to the data API, so the API's rules apply unchanged. The route sits under the `content_api` firewall of `config/packages/security.yaml` (pattern `^/api/content`), which the core already has.

Tests: `modules/mcp/tests/McpTest.php`, `modules/mcp/tests/AgentOAuthTest.php` (the apps we document), `modules/mcp/tests/BundleModuleTest.php` (connections made before the move); the bundle tests the login and the protocol themselves.
