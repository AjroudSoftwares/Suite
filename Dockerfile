# Ajroud Suite: one image, FrankenPHP serving Symfony (no nginx, no PHP-FPM). docs/10-editions-plan.md §7.
#   docker compose up --build        (compose.yaml: data volume, first admin, company)
# Private Composer packages (Enterprise modules, ajroudsoftwares/rss) need credentials at build time:
#   COMPOSER_AUTH='{"github-oauth":{"github.com":"<token>"}}' docker compose build
# The token is a build secret: it never ends up in an image layer.
FROM dunglas/frankenphp:1-php8.5 AS app

RUN install-php-extensions intl pdo_sqlite zip opcache apcu \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
ENV APP_ENV=prod APP_DEBUG=0 COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_MIRROR_PATH_REPOS=1 \
    DATABASE_URL="sqlite:////app/var/data/db.sqlite" SERVER_NAME=":80"

# Dependencies first, so code changes don't reinstall them.
COPY composer.json composer.lock symfony.lock ./
COPY packages ./packages
RUN --mount=type=secret,id=composer_auth,env=COMPOSER_AUTH \
    composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-progress

COPY . .
RUN composer dump-autoload --optimize --no-dev \
    && composer dump-env prod \
    && php bin/console importmap:install \
    && php bin/console sass:build \
    && php bin/console asset-map:compile \
    && rm -rf var/cache var/log tests modules/*/tests docs .git \
    && mkdir -p var/data

COPY docker/entrypoint.sh /usr/local/bin/suite-entrypoint
RUN chmod +x /usr/local/bin/suite-entrypoint

# Data (database, secret, company profile, backups) lives in /app/var/data: mount a volume there (compose.yaml does),
# or set SUITE_DATA_DIR to a persistent path (Azure App Service: /home/data, deploy/azure/main.bicep).
EXPOSE 80
HEALTHCHECK --interval=1m --timeout=5s --start-period=30s CMD curl -fsS http://localhost/health || exit 1
ENTRYPOINT ["suite-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
