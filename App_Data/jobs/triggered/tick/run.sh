#!/usr/bin/env bash
# Hourly clock of the app (App Service triggered WebJob, schedule in settings.job): app:tick dispatches TickEvent,
# which modules listen to for their scheduled work (Enterprise exchange module: scheduled exports).
# Runs as the owner of the database file, never as root (same reason as db-backup).
set -u
cd /home/site/wwwroot || exit 1

db=${DATABASE_URL:-}; db=${db#sqlite:///}
case "$db" in /*) ;; *) db=/home/data/db.sqlite ;; esac
cmd="php bin/console app:tick --no-interaction"

if [ "$(id -u)" = 0 ]; then
    owner=$(stat -c %U "$db" 2>/dev/null)
    if [ -z "$owner" ] || [ "$owner" = root ]; then
        echo "tick: $db is missing or owned by root, not running as root" >&2
        exit 1
    fi
    exec su -s /bin/sh "$owner" -c "$cmd"
fi
exec $cmd
