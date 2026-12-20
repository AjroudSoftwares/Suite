---
title: Home
nav_order: 1
description: Ajroud Suite, a company website and back office run with Claude. Quotes, invoices, CRM, purchases and stock, with every AI change reviewed.
permalink: /
---

# Ajroud Suite

A company website and back office in one app, built to be run with AI agents such as Claude.
{: .fs-6 .fw-300 }

Get started{: .btn .btn-primary .mr-2 } Connect Claude{: .btn .mr-2 } [Try the demo](https://demo.ajroudsoftwares.tn){: .btn }

## What you get

- **Public site** in French, English and Arabic (right-to-left included). Simple on purpose: home, about, contact form, a documentation link and the login button, with its own light design and dark mode. SEO and HTTP caching are already done; a module can replace the design or any page.
- **Back office** (`/admin`):
  - sales: requests, prospects, clients, deals on a pipeline board, tasks, time tracking;
  - billing: quotes, invoices (recurring too), credit notes, payments, a VAT summary per month, quarter or year;
  - purchases: suppliers, expenses with receipts;
  - stock: products, stock movements;
  - files, logs, backups, migrations.
- **Claude in the loop** (Enterprise): connect Claude in one minute. Then:
  - Claude scans receipts and supplier invoices;
  - it drafts quotes, records payments from a bank statement, and finds anomalies;
  - every change it makes waits for your approval.

  See Connect Claude and Billing with AI.
- **Your data, always**: export everything in one zip, import CSV files, read everything through the data API. See Import and export.
- **Easy to run**: one Docker command, or one click on Azure. PHP 8.5, Symfony 8, SQLite. No Node, no build step, no external database. See Get started.

## Editions

| | Community | Enterprise |
|---|---|---|
| Website, back office, CRM, quotes, invoices, purchases, stock | ✅ | ✅ |
| Export everything, CSV import, data API (read) | ✅ | ✅ |
| Data API writes, MCP server, Claude connector with review | | ✅ |
| AI prompts (scan expenses, draft quotes, anomalies…) | | ✅ |
| Client space, online quote acceptance | | ✅ |
| Azure Blob uploads and off-site backups | | ✅ |
| 24/7 support and included development days | | ✅ |

Community is free and MIT ([GitHub](https://github.com/AjroudSoftwares/Suite)). Enterprise modules come with a yearly licence: see Modules and licence and the [prices](https://ajroudsoftwares.tn/en/suite).

## For AI agents

The repository has [AGENTS.md](https://github.com/AjroudSoftwares/Suite/blob/main/AGENTS.md) and [llms.txt](https://github.com/AjroudSoftwares/Suite/blob/main/llms.txt), plus Claude Code skills: install, content, upgrade, health. With Claude Code, just ask it to "install the suite".
