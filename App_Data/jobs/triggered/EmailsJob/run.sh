#!/usr/bin/env bash
# Sends queued emails (App Service triggered WebJob, every hour from settings.job): consumes the Messenger async
# transport for 55 minutes, then stops, so each run ends before the next one starts. Without a time limit the
# consumer ran until the container restarted (shown as Aborted) and the hourly runs could not start.
# Runs as the owner of the database file, never as root (same reason as db-backup).
set -u
cd /home/site/wwwroot || exit 1

db=${DATABASE_URL:-}; db=${db#sqlite:///}
case "$db" in /*) ;; *) db=/home/data/db.sqlite ;; esac
cmd="php bin/console messenger:consume async --time-limit=3300 --memory-limit=256M --no-interaction"

if [ "$(id -u)" = 0 ]; then
    owner=$(stat -c %U "$db" 2>/dev/null)
    if [ -z "$owner" ] || [ "$owner" = root ]; then
        echo "emails: $db is missing or owned by root, not running as root" >&2
        exit 1
    fi
    exec su -s /bin/sh "$owner" -c "$cmd"
fi
exec $cmd
