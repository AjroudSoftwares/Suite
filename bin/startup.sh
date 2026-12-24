#!/usr/bin/env bash
# Runs as root at every container start (App Service startup command, set by the deploy workflow).
# /etc and /usr are reset at each start, so the server configuration is applied again each time.
# Nothing here may stop the container from starting: a problem is reported and the rest goes on.
root=/home/site/wwwroot
site=/etc/nginx/sites-available/default

cp "$site" /tmp/nginx-previous 2>/dev/null
if cp "$root/default" "$site" && nginx -t; then
    service nginx reload
else
    echo "startup: invalid nginx configuration, keeping the previous one" >&2
    [ -f /tmp/nginx-previous ] && cp /tmp/nginx-previous "$site"
fi

cp "$root/user-group.conf" /usr/local/etc/php-fpm.d/zz-docker.conf || echo "startup: PHP-FPM configuration not copied" >&2

# No longer used in production (see App\Kernel::getCacheDir)
rm -rf "$root/var/cache"

# Public demo: an App Service whose name contains "demo" (config/demo_env.php gives it its settings). Its data lives
# in /home/data, owned by the PHP-FPM user; the first start installs it and loads the demo company, in the
# background so the site comes up (about a minute of errors meanwhile); later starts run pending migrations and
# reload the demo company. The first admin's password is in
# /home/data/.admin-password (root only); visitors log in as demo / demo. SUITE_DEMO=0 turns all this off.
site_name=$(printf '%s' "${WEBSITE_SITE_NAME:-}" | tr '[:upper:]' '[:lower:]')
case "$site_name" in *demo*) demo=${SUITE_DEMO:-1} ;; *) demo=0 ;; esac
if [ "$demo" = 1 ]; then
    data=/home/data
    mkdir -p "$data" && chown nobody:nogroup "$data"
    if [ ! -L "$root/var/data" ]; then
        rm -rf "$root/var/data" && mkdir -p "$root/var" && ln -s "$data" "$root/var/data" || echo "startup: var/data not linked to $data" >&2
    fi
    if [ ! -s "$data/.secret" ]; then
        su -s /bin/sh nobody -c "php -r 'echo bin2hex(random_bytes(32));' > $data/.secret" || echo "startup: demo secret not written" >&2
    fi
    # A damaged database (SQLite on network storage, e.g. two resets meeting during a deploy) makes every reset fail
    # and the demo stays broken: its data is fictional, so the file is set aside and a new demo is installed below.
    if [ -s "$data/db.sqlite" ]; then
        su -s /bin/sh nobody -c "php $root/bin/sqlite-check.php $data/db.sqlite" > "$data/check.log" 2>&1
        if [ $? = 2 ]; then
            broken="$data/broken-$(date +%Y%m%d-%H%M%S)"
            mkdir -p "$broken" && mv "$data"/db.sqlite* "$broken"/ \
                && echo "startup: damaged demo database moved to $broken, installing a new demo" >&2 \
                || echo "startup: damaged demo database could not be moved" >&2
        fi
    fi
    if [ ! -s "$data/db.sqlite" ]; then
        password=$(php -r 'echo bin2hex(random_bytes(12));')
        ( umask 077 && printf '%s\n' "$password" > "$data/.admin-password" )
        website=https://${WEBSITE_HOSTNAME:-localhost}
        (
            cd "$root" && su -s /bin/sh nobody -c "php bin/console suite:install --no-interaction --admin=admin --admin-password=$password --company='Ajroud Suite (démo)' --website=$website \
                && php bin/console suite:demo:load --reset --no-interaction"
        ) > "$data/install.log" 2>&1 &
    else
        # Each start: pending migrations (app:migrate backs up first), then fresh demo data, so a release's new examples
        # show at once and not after the nightly reset.
        ( cd "$root" && su -s /bin/sh nobody -c "php bin/console app:migrate --no-interaction && php bin/console suite:demo:load --reset --no-interaction" ) > "$data/migrate.log" 2>&1 &
    fi
fi

exit 0
