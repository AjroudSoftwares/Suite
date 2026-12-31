#!/usr/bin/env bash
# Nightly reset of the public demo (App Service triggered WebJob, schedule in settings.job): empties the business
# data and loads the demo company again (suite:demo:load --reset), after any pending migration. Does nothing unless the App Setting SUITE_DEMO=1,
# so the job is harmless on every other install, production included (an App Service named *demo* counts as SUITE_DEMO=1).
# Runs as the owner of the database file, never as root (same reason as db-backup).
set -u
# An App Service named *demo* is a demo unless SUITE_DEMO=0 (config/demo_env.php).
case "$(printf '%s' "${WEBSITE_SITE_NAME:-}" | tr '[:upper:]' '[:lower:]')" in *demo*) SUITE_DEMO=${SUITE_DEMO:-1} ;; esac
[ "${SUITE_DEMO:-0}" = 1 ] || { echo "demo-reset: SUITE_DEMO is not 1, nothing to do"; exit 0; }
cd /home/site/wwwroot || exit 1

db=${DATABASE_URL:-}; db=${db#sqlite:///}
case "$db" in /*) ;; *) db=/home/data/db.sqlite ;; esac
# A deploy does not always restart the demo, whose start runs the migrations (bin/startup.sh): run them here too.
cmd="php bin/console app:migrate --no-interaction && php bin/console suite:demo:load --reset --no-interaction"

if [ "$(id -u)" = 0 ]; then
    owner=$(stat -c %U "$db" 2>/dev/null)
    if [ -z "$owner" ] || [ "$owner" = root ]; then
        echo "demo-reset: $db is missing or owned by root, not running as root" >&2
        exit 1
    fi
    exec su -s /bin/sh "$owner" -c "$cmd"
fi
exec sh -c "$cmd"
