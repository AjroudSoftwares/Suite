---
name: suite-install
description: Install Ajroud Suite (company website + back office) on this machine or a server, with Docker or plain PHP, and set it up for the user's company. Use when the user asks to install, set up or try the suite.
---

# Install Ajroud Suite

Ask once for what you cannot guess: company name, public URL, admin username and email. Generate the admin password yourself (`openssl rand -base64 18`), give it to the user once, never write it in a file in the repository.

## With Docker (preferred)

1. `docker compose version` must work; otherwise install Docker or use the PHP route.
2. Enterprise modules are installed with the licence (its id and key are the Composer login of `https://ajroudsoftwares.tn/composer`): `export COMPOSER_AUTH='{"http-basic":{"ajroudsoftwares.tn":{"username":"<licence id>","password":"<licence key>"}}}'` (ask the user to set it in their shell; do not print it).
3. Run:
   ```bash
   SUITE_ADMIN=<username> SUITE_ADMIN_EMAIL=<email> SUITE_ADMIN_PASSWORD='<password>' \
   SUITE_COMPANY='<company>' SUITE_WEBSITE='<public url>' docker compose up -d --build
   ```
4. Wait for `docker compose ps` to show `healthy`, then `curl -s http://localhost:8080/health`.

## With PHP

PHP 8.5 with `pdo_sqlite`, `intl`, `sodium`; Composer 2.

```bash
composer install --no-dev --optimize-autoloader
printf 'APP_ENV=prod\nAPP_SECRET=%s\nDATABASE_URL="sqlite:///%%kernel.project_dir%%/var/data/db.sqlite"\n' "$(openssl rand -hex 16)" > .env.local
php bin/console suite:install --admin=<username> --admin-email=<email> --admin-password='<password>' --company='<company>' --website='<public url>'
php bin/console cache:clear
```

Point the web server's document root at `public/` (any PHP server; FrankenPHP or nginx + PHP-FPM in production).

## Then

- Emails: set `MAILER_DSN`, `MAILER_SENDER`, `OWNER_EMAILS` (receives contact requests) and `ALERT_EMAIL_TO`. Without them the contact form works but nobody is told.
- Enterprise licence: `SUITE_LICENCE=<key>` (or the key in `var/data/licence.key`); check admin → Paramètres → Licence.
- Logo and social links: `var/data/company.yaml`.
- Agents: set `CONTENT_API_TOKEN` (`openssl rand -hex 32`) and `CONTENT_API_USER=<username>` on the server, and the same token as `SUITE_API_TOKEN` plus `SUITE_URL` in the local `.env.local`, for the suite-content skill.
- One instance only (SQLite). Back up `var/data` (Docker does a daily copy in `var/data/backups`).

Report: URL, admin username, where the data lives, what is still unset.
