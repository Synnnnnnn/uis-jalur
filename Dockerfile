# syntax=docker/dockerfile:1
#
# e-LNPT UIS production image.
#
#   docker build -t elnpt:local .
#
# Three stages:
#   1. vendor  Composer packages (no dev packages). The front-end build needs some of them
#              (Flux's CSS lives in vendor/livewire/flux), so this comes first.
#   2. assets  Vite build of resources/ into public/build.
#   3. app     The image that runs: PHP-FPM + NGINX from serversideup/php, as the unprivileged
#              www-data user, listening on 8080. Only code, vendor and built assets go in:
#              no .env, no storage contents, no tests, no node_modules (see .dockerignore).
#
# Runtime settings (database, APP_KEY, mail...) come from environment variables at deploy
# time, never from a file baked into the image.

ARG PHP_VERSION=8.4
ARG NODE_VERSION=22

############################################################################################
# 1. Composer packages
############################################################################################
FROM serversideup/php:${PHP_VERSION}-cli AS vendor

USER root
# Filament needs intl; everything else Laravel needs (pdo_mysql, zip, opcache...) is in the base image.
RUN install-php-extensions intl
USER www-data

WORKDIR /var/www/html

# Only the lock files first, so this layer is cached until dependencies change.
COPY --chown=www-data:www-data composer.json composer.lock ./
RUN composer install \
        --no-dev \
        --no-interaction \
        --no-progress \
        --prefer-dist \
        --no-scripts \
        --no-autoloader

############################################################################################
# 2. Front-end assets
############################################################################################
FROM node:${NODE_VERSION}-bookworm-slim AS assets

WORKDIR /app

COPY package.json package-lock.json .npmrc ./
RUN npm ci --no-audit --no-fund

# The rest of the project (Tailwind scans the views; app.css imports Flux from vendor/).
COPY . .
COPY --from=vendor /var/www/html/vendor ./vendor

RUN npm run build

############################################################################################
# 3. Runtime image
############################################################################################
FROM serversideup/php:${PHP_VERSION}-fpm-nginx AS app

USER root
RUN install-php-extensions intl
USER www-data

# Production settings (each can be overridden per container in compose):
#  - OPcache on; uploads up to 20 MB (evidence files), same limit in NGINX and PHP;
#  - the health check asks Laravel itself (/up, defined in bootstrap/app.php);
#  - migrations and caches run only in the container where compose turns AUTORUN on;
#  - logs go to stderr, so `docker compose logs` shows them and Docker rotates them.
ENV PHP_OPCACHE_ENABLE=1 \
    PHP_MEMORY_LIMIT=256M \
    PHP_UPLOAD_MAX_FILE_SIZE=20M \
    PHP_POST_MAX_SIZE=25M \
    NGINX_CLIENT_MAX_BODY_SIZE=25M \
    HEALTHCHECK_PATH=/up \
    AUTORUN_ENABLED=false \
    LOG_CHANNEL=stderr

WORKDIR /var/www/html

COPY --chown=www-data:www-data --from=vendor /var/www/html/vendor ./vendor
COPY --chown=www-data:www-data . .
COPY --chown=www-data:www-data --from=assets /app/public/build ./public/build

# storage/ is left out of the build context on purpose (locally it holds real uploads and the
# staff export). Recreate the empty folders Laravel expects; real files live on a volume.
# Then: autoloader, package discovery, and Filament's CSS/JS (generated, not committed).
# Finally make sure no cached config from the build ends up in the image.
RUN mkdir -p \
        storage/app/private \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && composer dump-autoload --no-dev --optimize --no-interaction --no-scripts \
    && php artisan package:discover --ansi \
    && php artisan filament:assets \
    && rm -f bootstrap/cache/config.php bootstrap/cache/routes-v7.php bootstrap/cache/events.php

EXPOSE 8080
