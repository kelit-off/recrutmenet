# syntax=docker/dockerfile:1.7
#
# Image unique pour l'application web (FrankenPHP), le worker de queue et le scheduler.
#   docker build -t ghcr.io/<organisation>/recrutement:<version> .

ARG PHP_VERSION=8.3

# --- Base : FrankenPHP + extensions PHP -------------------------------------
FROM dunglas/frankenphp:1-php${PHP_VERSION} AS base

RUN install-php-extensions \
        bcmath \
        intl \
        opcache \
        pcntl \
        pdo_pgsql \
        zip

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# --- Dépendances PHP ---------------------------------------------------------
FROM base AS vendor

COPY composer.json composer.lock ./
RUN composer install \
        --no-dev \
        --no-interaction \
        --no-scripts \
        --no-autoloader \
        --prefer-dist

# --- Assets front (Vite + Tailwind) -----------------------------------------
FROM node:22-alpine AS assets

WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY vite.config.js ./
COPY resources ./resources
COPY app/Livewire ./app/Livewire
# Tailwind scanne les vues de pagination de Laravel.
COPY --from=vendor /app/vendor/laravel/framework/src/Illuminate/Pagination/resources/views ./vendor/laravel/framework/src/Illuminate/Pagination/resources/views
RUN npm run build

# --- Image finale ------------------------------------------------------------
FROM base AS app

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    SERVER_NAME=:8080 \
    PHP_INI_SCAN_DIR=":$PHP_INI_DIR/app.conf.d"

RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && mkdir -p "$PHP_INI_DIR/app.conf.d" \
    && printf '%s\n' \
        'opcache.enable=1' \
        'opcache.validate_timestamps=0' \
        'opcache.memory_consumption=192' \
        'memory_limit=256M' \
        'expose_php=Off' \
        > "$PHP_INI_DIR/app.conf.d/app.ini"

COPY --from=vendor /app/vendor ./vendor
COPY . .
COPY --from=assets /app/public/build ./public/build

RUN composer dump-autoload --no-dev --classmap-authoritative --no-interaction \
    && php artisan package:discover --ansi \
    && php artisan filament:upgrade \
    && rm -f .env \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && useradd --uid 1000 --create-home --shell /usr/sbin/nologin app \
    && chown -R app:app storage bootstrap/cache /data/caddy /config/caddy

COPY --chmod=755 deploy/docker/entrypoint.sh /usr/local/bin/app-entrypoint

USER app

EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s CMD curl -fsS http://127.0.0.1:8080/up || exit 1

ENTRYPOINT ["app-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
