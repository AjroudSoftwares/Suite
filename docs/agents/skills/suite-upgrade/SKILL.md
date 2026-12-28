---
name: suite-upgrade
description: Upgrade an Ajroud Suite install to a new version (code, dependencies, database migrations) with a backup first. Use when the user asks to update or upgrade the suite or a module.
---

# Upgrade Ajroud Suite

1. Read the CHANGELOG / release notes between the installed and the target version; tell the user about anything marked breaking.
2. Backup: `php bin/console app:sqlite --backup --keep=14` (Docker: `docker compose exec suite php bin/console app:sqlite --backup --keep=14`). Stop if it fails.
3. Code:
   - Docker: `git pull` (or the new release), then `docker compose up -d --build`. The container runs migrations at start.
   - PHP: `git pull`, `composer install --no-dev --optimize-autoloader`, `php bin/console cache:clear`.
   - Enterprise modules (`ajroud-suite/*` in `composer.json`): after `git pull`, `composer update 'ajroud-suite/*'`. If one is required as `^0.x`, it never updates: `composer require 'ajroud-suite/<name>:*'` for each, once. On a `composer.lock` conflict: `git checkout --theirs composer.lock`, then that command. Check that `composer show 'ajroud-suite/*'` gives the core's version.
4. Migrations (PHP route): admin → Paramètres → Migrations, or `php bin/console app:migrate` (backs up, runs them one at a time). Never `doctrine:migrations:migrate`.
5. Check: `curl -s $SITE/health` says ok, the home page and `/admin` open, admin → Paramètres → Licence shows no warning.
6. If something broke: restore the backup from `var/data/backups` (`cp` it over `var/data/db.sqlite` with the site stopped) and go back to the previous code.

Report the old and new versions, migrations applied, and the check results.
