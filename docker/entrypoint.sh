#!/bin/sh
# Container start: secret, first install or migrations, warm cache, then the server (CMD).
# Settings (compose.yaml / docker run -e): SUITE_ADMIN, SUITE_ADMIN_PASSWORD, SUITE_ADMIN_EMAIL, SUITE_COMPANY,
# SUITE_WEBSITE for the first start; APP_SECRET (generated into the data volume when not given);
# SUITE_DATA_DIR: keep the data in another persistent directory (Azure App Service: /home/data).
set -e
cd /app
data=var/data
if [ -n "$SUITE_DATA_DIR" ] && [ ! -L "$data" ]; then
    mkdir -p "$SUITE_DATA_DIR"
    rm -rf "$data" && ln -s "$SUITE_DATA_DIR" "$data"
fi
mkdir -p "$data"

if [ -z "$APP_SECRET" ]; then
    [ -s "$data/.secret" ] || php -r 'echo bin2hex(random_bytes(32));' > "$data/.secret"
    APP_SECRET=$(cat "$data/.secret")
    export APP_SECRET
fi

if [ ! -s "$data/db.sqlite" ]; then
    echo "First start: installing Ajroud Suite"
    php bin/console suite:install --no-interaction \
        --admin="${SUITE_ADMIN:-admin}" \
        --admin-email="${SUITE_ADMIN_EMAIL:-}" \
        --admin-password="${SUITE_ADMIN_PASSWORD:?Set SUITE_ADMIN_PASSWORD (12 characters or more) for the first start}" \
        --company="${SUITE_COMPANY:-My company}" \
        --website="${SUITE_WEBSITE:-http://localhost}" \
        --company-file="$data/company.yaml"
else
    # Backup first, then pending migrations one at a time (App\Command\MigrateCommand).
    php bin/console app:migrate --no-interaction || echo "entrypoint: migrations failed, see Paramètres → Migrations" >&2
fi

php bin/console cache:clear --no-warmup >/dev/null && php bin/console cache:warmup >/dev/null

# Database backups in var/data/backups (14 days): one now, then daily. /health reports a backup older than 36h.
# With Azure storage (Enterprise cloud module), each backup also goes off-site.
backup="php bin/console app:sqlite --backup --keep=14"
[ -n "$AZURE_STORAGE_CONNECTION_STRING" ] && backup="$backup --offsite"
$backup >/dev/null || echo "entrypoint: backup failed" >&2
( while sleep 86400; do $backup >/dev/null || echo "backup failed" >&2; done ) &

# Hourly clock (app:tick): scheduled work of the modules, e.g. scheduled exports.
( while sleep 3600; do php bin/console app:tick --no-interaction >/dev/null || echo "tick failed" >&2; done ) &

# Public demo (SUITE_DEMO=1): fresh demo data at each start, then every 24 hours (suite:demo:load --reset).
if [ "$SUITE_DEMO" = 1 ]; then
    demo="php bin/console suite:demo:load --reset --no-interaction"
    $demo >/dev/null || echo "entrypoint: demo load failed" >&2
    ( while sleep 86400; do $demo >/dev/null || echo "demo reset failed" >&2; done ) &
fi

exec "$@"
