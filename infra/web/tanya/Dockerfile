# tanya.guru app image (10 Oct 2026): Laravel served by FrankenPHP (web server + PHP in one process).
# Build context = repository root (compose.yaml sets it), so the app source and this folder are both reachable.
# Nothing secret goes into the image: APP_KEY and database passwords come from secrets/tanya.env at run time.

FROM composer:2 AS vendor
WORKDIR /app
COPY tanya-guru/app/composer.json tanya-guru/app/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress --ignore-platform-req=ext-gd
COPY tanya-guru/app/ ./
RUN composer dump-autoload --no-dev --optimize --no-scripts \
 && rm -rf storage/logs/* storage/framework/cache/data/* storage/framework/sessions/* storage/framework/views/* \
           bootstrap/cache/*.php tests node_modules .env

FROM dunglas/frankenphp:1.13.5-php8.4-alpine
# The stock binary carries a file capability (bind ports < 1024). With all capabilities dropped and
# no-new-privileges such a binary cannot even start, and :8080 does not need it: strip it.
RUN install-php-extensions pdo_mysql intl zip bcmath pcntl gd \
 && apk add --no-cache --virtual .setcap libcap-utils \
 && setcap -r /usr/local/bin/frankenphp \
 && apk del .setcap \
 && adduser -D -H -u 1000 app
COPY infra/web/tanya/php.ini $PHP_INI_DIR/conf.d/zz-app.ini
COPY infra/web/tanya/Caddyfile /etc/frankenphp/Caddyfile
COPY infra/web/tanya/entrypoint.sh /usr/local/bin/app-entrypoint
COPY --from=vendor /app /app
# Code stays root-owned (the app user cannot change it); only storage/ is the app's, and a new
# tanya-storage volume copies this ownership on first use. UID 1000 also owns the backed-up runtime folder.
RUN chown -R app:app /app/storage
WORKDIR /app
# Caddy keeps its state under XDG dirs; both live on tmpfs because the container is read-only.
ENV XDG_CONFIG_HOME=/tmp/caddy/config XDG_DATA_HOME=/tmp/caddy/data
USER app
EXPOSE 8080
ENTRYPOINT ["app-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
