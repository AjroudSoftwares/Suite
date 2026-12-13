# Ajroud Suite

A company website and back office in one app, built to be run and fed by AI agents.

- **Public site** in French, English and Arabic (right-to-left included): services, articles, projects, contact and meeting forms, SEO and caching done.
- **Back office** (`/admin`): requests, meetings, prospects, clients, quotes and invoices (PDF, emailed with a signed link), news feeds, files, logs, backups, migrations.
- **Data API** for agents and scripts: read content and business data with a token (writing: Enterprise) ([docs/08-content-api.md](docs/08-content-api.md)).
- **AI-ready**: [AGENTS.md](AGENTS.md), [llms.txt](llms.txt) and Claude Code skills in `.claude/skills/` (install, content, upgrade, health).

PHP 8.5 · Symfony 8 · SQLite · no Node, no build step.

## Run it

```bash
SUITE_ADMIN_PASSWORD='at-least-12-characters' SUITE_COMPANY='Acme' docker compose up -d --build
```

Open http://localhost:8080 (admin: `/admin/`, user `admin`).

On Azure (one App Service, data on its persistent storage): [![Deploy to Azure](https://aka.ms/deploytoazurebutton)](https://portal.azure.com/#create/Microsoft.Template/uri/https%3A%2F%2Fraw.githubusercontent.com%2FAjroudSoftwares%2Fsuite%2Fmain%2Fdeploy%2Fazure%2Fazuredeploy.json) or [deploy/azure](deploy/azure/README.md). Without Docker, or to configure emails, your company texts and the API: [AGENTS.md](AGENTS.md). With Claude Code, just ask: "install the suite".

## Editions

| | Community | Enterprise |
|---|---|---|
| Website, back office, quotes and invoices | ✅ | ✅ |
| Data API: read | ✅ | ✅ |
| Data API: write (scripts, agents) | | ✅ |
| Client space (clients log in, see quotes and invoices) | | ✅ |
| Online quote acceptance | | ✅ |
| Azure Blob uploads and off-site backups | | ✅ |
| MCP server and Claude connector (OAuth, per-resource access set in the admin) | | ✅ |
| Support with response times | | ✅ |

Community is free and MIT. Enterprise modules are Composer packages with a yearly licence, installed with the licence as login ([modules/README.md](modules/README.md#install-an-enterprise-module)); contact us through https://ajroudsoftwares.tn.

## Develop

```bash
composer install
composer check      # lints, PHPStan, PHPUnit
```

Contributions welcome: one pull request per change, `composer check` green, texts in all three languages.

## License

MIT, see [LICENSE](LICENSE).
