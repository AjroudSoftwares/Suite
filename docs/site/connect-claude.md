---
title: Connect Claude
nav_order: 3
description: Connect Claude (or any MCP client) to Ajroud Suite with OAuth, choose what it may read and change, and review every change it makes.
---

# Connect Claude
{: .no_toc }

Enterprise, `mcp` module
{: .label .label-purple }

Claude reads and changes your data through the suite's MCP server. This works the same with any [Model Context Protocol](https://modelcontextprotocol.io) client. You decide what it may touch, and every change it makes waits for an admin's approval.

1. TOC
{:toc}

## 1. Choose what agents may do

Open Paramètres → **AI agents** (`/admin/settings/agents`). For each resource, pick one of:

- **No access**;
- **Read**;
- **Read and change**.

The default is no access. The setting applies at once to every connected app.

Typical setups:

| Use | Read | Read and change |
|---|---|---|
| Scan expenses | suppliers, expenses | suppliers, expenses |
| Draft quotes | clients, prospects, products, services, quotes | quotes, document lines |
| Find anomalies, month review | invoices, payments, expenses, products, deals, tasks | – |
| Website writer | services, articles, projects | services, articles, projects |

Admin accounts and signatures are never more than *Read*. Nothing can be deleted through the API.

## 2. Add the connector

The suite is its own OAuth 2.1 server, so all you need is the address. There is no token to copy.

- **Claude** (web, desktop, mobile): Settings → Connectors → *Add custom connector*, then paste `https://your-site.example/api/content/_mcp`.
- **Claude Code**: `claude mcp add --transport http suite https://your-site.example/api/content/_mcp`

Claude opens your site's consent page. Log in as an admin, check the app's name and where it sends you back, then click **Approve**. From then on, Claude acts as you (you are recorded as the author of its changes), within the permissions above. To revoke a connection, use the same settings page.

For scripts, use the token instead: `Authorization: Bearer <CONTENT_API_TOKEN>`. The data API page shows how. Token writes are not reviewed and not limited by the permissions, so keep the token like a password.

## 3. Review what Claude changes

Whatever Claude creates or changes is saved at once, but marked **AI · to review**:

- Lists and detail pages show the badge. The detail page shows each changed field, before → after, with **Approve** and **Reject**. A quote or invoice also shows the changes to its lines.
- Paramètres → AI agents lists every pending change, with the same buttons.
- A quote or invoice with pending changes **cannot be sent** to the client.
- **Reject** undoes the change: an edit gets its previous values back, and a creation is deleted.
- Claude is told that its changes await review. Successive edits of the same record make one review.

## Ready-made prompts

In Claude, the connector's menu offers these jobs. Each one uses the tools below, so its writes are reviewed like any other.

| Prompt | What Claude does |
|---|---|
| `scan_expense` | reads attached receipts or supplier invoices (photo, screenshot, PDF), finds or creates the supplier, checks for duplicates, creates the expenses |
| `record_payments` | reads a bank statement (screenshot, PDF, CSV), matches transfers to open invoices, records payments |
| `scan_to_document` | turns a purchase order, a brief, an email or a photo of notes into a quote or invoice with lines |
| `draft_quote` | prices a quote from your products, services and similar past quotes |
| `edit_document` | applies a change to a quote or invoice and its lines |
| `find_anomalies` | runs the anomaly checks, verifies each record, proposes fixes |
| `month_review` | invoiced, paid, unpaid, expenses by category, margin, quotes won (read-only) |
| `follow_up_unpaid` | drafts a reminder email for each overdue invoice, in the client's language |
| `vat_summary` | VAT collected minus VAT paid, by rate, for your accountant (read-only) |
| `import_data` | maps a CSV or Excel sheet, checks every line without saving, imports after your OK, can save the mapping as a profile for next time |
| `qualify_leads` | ranks new contact and meeting requests, proposes prospects, drafts replies |
| `pipeline_review` | open deals by stage, weighted forecast, stuck deals, next steps as tasks |
| `plan_follow_ups` | turns a meeting note, an email or overdue items into tasks |
| `translate_content` | fills missing French, English or Arabic texts of services, articles, projects |

## Tools

| Tool | What it does |
|---|---|
| `list_resources` | resources, their fields and types, what the agent may do |
| `list_items`, `get_item` | read records |
| `create_item`, `create_items` | create one record, or up to 50 in one call (results per item) |
| `update_item` | change a record |
| `find_anomalies` | deterministic checks, see Billing with AI |
| `site_health` | the `/health` report |

Every tool call goes through the data API, so its validation, permissions and write log apply.
