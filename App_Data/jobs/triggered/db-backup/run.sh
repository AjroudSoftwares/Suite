#!/usr/bin/env bash
# Nightly SQLite backup (App Service triggered WebJob, schedule in settings.job).
# Consistent copy with VACUUM INTO to /home/data/backups (kept 14 days), then a gzipped copy to the private Blob
# container "backups" (kept 30 days; needs the App Setting AZURE_STORAGE_CONNECTION_STRING).
# Runs as the owner of the database file, never as root: root-owned journal files lock the site out.
set -u
cd /home/site/wwwroot || exit 1

# App Setting, e.g. sqlite:////home/data/db.sqlite
db=${DATABASE_URL:-}; db=${db#sqlite:///}
case "$db" in /*) ;; *) db=/home/data/db.sqlite ;; esac
cmd="php bin/console app:sqlite --backup --keep=14 --offsite --offsite-keep=30 --no-interaction"

if [ "$(id -u)" = 0 ]; then
    owner=$(stat -c %U "$db" 2>/dev/null)
    if [ -z "$owner" ] || [ "$owner" = root ]; then
        echo "db-backup: $db is missing or owned by root, not running as root (see docs/02-deployment.md §4b)" >&2
        exit 1
    fi
    exec su -s /bin/sh "$owner" -c "$cmd"
fi
exec $cmd
