---
title: Connect your AI
redirect_from: /connect-claude.html
nav_order: 3
description: Connect Claude, ChatGPT, Microsoft Copilot, VS Code, Codex, Gemini CLI, Cursor or any MCP app to Ajroud Suite, choose what it may read and change, and review every change it makes.
---

# Connect your AI
{: .no_toc }

Enterprise, `mcp` module
{: .label .label-purple }

Your AI app reads and changes your data through the suite's MCP server. [Model Context Protocol](https://modelcontextprotocol.io) is an open standard, so you keep the assistant you already use and can change it later. You decide what it may touch, and every change it makes waits for an admin's approval.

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

The suite is its own OAuth 2.1 server, so all you need is the address: `https://your-site.example/api/content/_mcp`. There is no token to copy. The site must be reachable over https; an app running on your own computer can also use `http://localhost`.

| App | Where to add it |
|---|---|
| **Claude** (web, desktop, mobile) | Settings → Connectors → *Add custom connector*, paste the address |
| **Claude Code** | `claude mcp add --transport http suite https://your-site.example/api/content/_mcp`, then `/mcp` to log in |
| **ChatGPT** (web) | [Plugins](https://chatgpt.com/plugins) → **+** → *Add custom MCP server*, paste the address as *Server URL*, choose **OAuth**, then *Create as a plugin*. Install it, and type `@` in a conversation to use it. Your plan or workspace admin may restrict custom servers |
| **Microsoft Copilot** ([Copilot Studio](https://learn.microsoft.com/en-us/microsoft-copilot-studio/mcp-add-existing-server-to-agent)) | your agent → Tools → *Add a tool* → Model Context Protocol, paste the address, authentication **OAuth 2.0**, type **Dynamic discovery** |
| **VS Code** (GitHub Copilot) | Command Palette → *MCP: Add Server…* → *HTTP*, paste the address, then allow the login |
| **Codex** | `codex mcp add suite --url https://your-site.example/api/content/_mcp`, then `codex mcp login suite` |
| **Gemini CLI** | `gemini mcp add --transport http suite https://your-site.example/api/content/_mcp`, then `/mcp auth suite` |
| **Cursor** | in `.cursor/mcp.json`: `{"mcpServers": {"suite": {"url": "https://your-site.example/api/content/_mcp"}}}`, then log in from its MCP settings |

These menus change often: if one has moved, look for "custom connector" or "MCP server" in the app's own help.

**Any other app** works if it supports remote MCP servers over *Streamable HTTP* and OAuth with *dynamic client registration*. An app that only accepts an API key can use the [token](#scripts-and-tokens) as a Bearer header.

The app opens your site's consent page. Log in as an admin, check the app's name and where it sends you back, then click **Approve**. From then on, the app acts as you (you are recorded as the author of its changes), within the permissions above. To revoke a connection, use the same settings page.

### Scripts and tokens

For scripts, use the token instead: `Authorization: Bearer <CONTENT_API_TOKEN>`. The data API page shows how. Token writes are not reviewed and not limited by the permissions, so keep the token like a password.

## 3. Review what the AI changes

Whatever the app creates or changes is saved at once, but marked **AI · to review**:

- Lists and detail pages show the badge. The detail page shows each changed field, before → after, with **Approve** and **Reject**. A quote or invoice also shows the changes to its lines.
- Paramètres → AI agents lists every pending change, with the same buttons.
- A quote or invoice with pending changes **cannot be sent** to the client.
- **Reject** undoes the change: an edit gets its previous values back, and a creation is deleted.
- The app is told that its changes await review. Successive edits of the same record make one review.

## Ready-made prompts

The connector comes with these jobs. Claude lists them in the connector's menu; not every app shows MCP prompts, and there you just ask for the job in your own words. Each one uses the tools below, so its writes are reviewed like any other.

| Prompt | What the AI does |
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
| `invoice_time` | turns the billable hours not invoiced yet into one draft invoice per client, with a line per entry |
| `translate_content` | fills the texts of services, articles and projects missing in one of the site's languages |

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
