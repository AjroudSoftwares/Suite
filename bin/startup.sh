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

exit 0
