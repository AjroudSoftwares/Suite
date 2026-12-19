---
title: Upgrade
nav_order: 9
description: Upgrade an Ajroud Suite install with Docker, on Azure or with plain PHP; migrations and backups.
---

# Upgrade

Every upgrade backs up the database before running migrations, one at a time. Code always works before its migration has run, so there is no maintenance window.

| Install | Upgrade |
|---|---|
| Docker | `git pull && docker compose up -d --build` (your own image with modules: rebuild it with the same `COMPOSER_AUTH`) |
| Azure (public image) | restart the App Service: `az webapp restart -g my-suite -n my-suite` |
| Without Docker | `git pull`, `composer install --no-dev -o`, `php bin/console cache:clear`, then Paramètres → Migrations |
| Enterprise modules | `composer update 'ajroud-suite/*'`, then Paramètres → Migrations |

Paramètres → Licence shows the latest release, from the daily check-in. Containers apply migrations at start. Elsewhere, open Paramètres → Migrations: it lists pending migrations, backs up, and runs them. Never run `doctrine:migrations:migrate` directly.

If something goes wrong, the backups are in Paramètres → Sauvegardes (and in `var/data/backups`). Each is a complete SQLite file.

With Claude Code, ask it to "upgrade the suite": the repository's `suite-upgrade` skill does the steps above and checks `/health` afterwards.
