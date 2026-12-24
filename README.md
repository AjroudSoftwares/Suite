# Ajroud Suite

The next-generation, AI-driven ERP and CRM for small companies: sales, billing, purchases, stock and a company website in one app, run with the AI you already use.

- **Public site** in English, French, Arabic (right-to-left), Spanish, German, Italian and Portuguese: a simple site of its own (home, about, contact form, documentation link, login), SEO and caching done. A module can replace its design or any page.
- **Back office** (`/admin`): requests, meetings, prospects, clients and their contact people, notes on any record, deals, tasks, a calendar and time; quotes, invoices and credit notes with lines (PDF, emailed with a signed link and your own email texts), delivery notes, payments, client statements, sales reports; suppliers and expenses; products and stock; your own custom fields; news feeds, files, logs, backups, migrations.
- **Your data, always**: export everything in one zip (database, JSON and CSV per resource, uploads), CSV import on business lists.
- **Data API** for agents and scripts: read content and business data with a token (writing: Enterprise) ([docs/08-content-api.md](docs/08-content-api.md)).
- **Your AI in the loop** (Enterprise): connect Claude, ChatGPT, Microsoft Copilot, VS Code, Codex or any MCP app with OAuth; it scans receipts, drafts quotes, records payments and finds anomalies, and every change it makes awaits an admin's approval.
- **AI-ready**: [AGENTS.md](AGENTS.md), [llms.txt](llms.txt) and Claude Code skills in `.claude/skills/` (install, content, upgrade, health).

PHP 8.5 · Symfony 8 · SQLite · no Node, no build step. Documentation: https://docs.ajroudsoftwares.tn

## Run it

```bash
SUITE_ADMIN_PASSWORD='at-least-12-characters' SUITE_COMPANY='Acme' docker compose up -d --build
```

Open http://localhost:8080 (admin: `/admin/`, user `admin`).

On Azure (one App Service, data on its persistent storage): [![Deploy to Azure](https://aka.ms/deploytoazurebutton)](https://portal.azure.com/#create/Microsoft.Template/uri/https%3A%2F%2Fraw.githubusercontent.com%2FAjroudSoftwares%2FSuite%2Fmain%2Fdeploy%2Fazure%2Fazuredeploy.json) or [deploy/azure](deploy/azure/README.md). Without Docker, or to configure emails, your company texts and the API: [AGENTS.md](AGENTS.md). With Claude Code, just ask: "install the suite".

## Editions

| | Community | Enterprise |
|---|---|---|
| Website, back office, CRM, quotes, invoices, purchases, stock | ✅ | ✅ |
| Export everything, CSV import | ✅ | ✅ |
| Data API: read | ✅ | ✅ |
| Data API: write (scripts, agents) | | ✅ |
| Client space (clients log in, see quotes and invoices) | | ✅ |
| Online quote acceptance | | ✅ |
| Azure Blob uploads and off-site backups | | ✅ |
| MCP server and AI connector (Claude, ChatGPT, Copilot, any MCP app; OAuth, per-resource access set in the admin, review of AI changes) | | ✅ |
| AI prompts (scan expenses, draft quotes, record payments…) and anomaly checks | | ✅ |
| 24/7 support, included development days | | ✅ |

Community is free and MIT. Enterprise modules are Composer packages with a yearly licence, installed with the licence as login ([modules/README.md](modules/README.md#install-an-enterprise-module)); contact us through https://ajroudsoftwares.tn.

## Develop

```bash
composer install
composer check      # lints, PHPStan, PHPUnit
```

Contributions welcome: one pull request per change, `composer check` green, texts in all seven languages.

## License

MIT, see [LICENSE](LICENSE).
