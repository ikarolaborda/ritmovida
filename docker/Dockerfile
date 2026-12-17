# syntax=docker/dockerfile:1.7

# Heartbeat — multi-stage Dockerfile.
#
# Stages (each is reusable as a `target:` from docker-compose or `docker buildx build --target=...`):
#
#   base              shared PHP 8.6 runtime + extensions + composer + tini + unprivileged user
#   composer-prod     `composer install --no-dev` with a BuildKit cache mount      → /app/vendor
#   composer-dev      `composer install` (incl. dev deps) with a BuildKit cache mount
#   node-deps         `npm ci` with a BuildKit cache mount                        → /app/node_modules
#   frontend-build    `npm run build` (Vite) using node-deps                       → /app/public/build
#   app-dev           base + composer-dev + node binaries; entrypoint bootstraps a dev container
#   app-prod          base + composer-prod + frontend-build assets baked in; runs read-only
#   ci                base + composer-dev as root, optimized for CI/test runs
#
# The default `target` is `app-dev`. docker-compose.yml selects per service.

ARG PHP_VERSION=8.6
ARG NODE_VERSION=26
ARG COMPOSER_VERSION=2.11
# phpredis 6.3.0 fails to compile against PHP 8.6. Revisit at 6.4 stable.
# The runtime images no longer consistently ship a pecl executable. Mount
# the verified source into both builds, compiling against each image's PHP ABI.
FROM scratch AS redis-source
ADD --checksum=sha256:c5d77fdc847ace8168e5aa6167257d0c5fd0e4eda12c27477733f1548fd98b92 \
    https://pecl.php.net/get/redis-6.4.0RC3.tgz /redis.tgz

# -----------------------------------------------------------------------------
# composer-bin — pinned composer image, used as a `COPY --from=` source.
# Promoting it to a named stage means the version ARG only needs to resolve
# here (in a `FROM` line, where global ARGs are always visible).
# -----------------------------------------------------------------------------
FROM composer:${COMPOSER_VERSION} AS composer-bin

# -----------------------------------------------------------------------------
# base — installed once, reused everywhere
# -----------------------------------------------------------------------------
FROM php:${PHP_VERSION}-fpm-alpine AS base

ARG APP_USER=heartbeat
ARG APP_UID=1000
ARG APP_GID=1000

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_NO_INTERACTION=1 \
    COMPOSER_MEMORY_LIMIT=-1 \
    PHP_OPCACHE_VALIDATE_TIMESTAMPS=1 \
    PHP_OPCACHE_MAX_ACCELERATED_FILES=20000 \
    PHP_OPCACHE_MEMORY_CONSUMPTION=192 \
    PHP_OPCACHE_INTERNED_STRINGS_BUFFER=16 \
    PATH=/var/www/html/vendor/bin:$PATH

# Minimal Alpine runtime tools that we want regardless of which PHP extensions
# end up installed (shell, healthcheck client, tini for PID 1, tzdata, git for
# composer's VCS sources, …).
RUN apk add --no-cache \
        bash \
        ca-certificates \
        curl \
        fcgi \
        git \
        tini \
        tzdata \
        unzip

# `install-php-extensions` (mlocati) is the de-facto standard for PHP Docker
# images. It resolves the right system packages, pulls prebuilt extension
# binaries where available, and cleans up the build toolchain afterwards.
ADD --chmod=0755 \
    https://github.com/mlocati/docker-php-extension-installer/releases/latest/download/install-php-extensions \
    /usr/local/bin/install-php-extensions

RUN install-php-extensions \
        bcmath \
        gd \
        intl \
        mbstring \
        opcache \
        pcntl \
        pdo_pgsql \
        pgsql \
        zip \
    && rm -rf /tmp/* /var/cache/apk/*

RUN --mount=from=redis-source,source=/redis.tgz,target=/tmp/redis.tgz \
    docker-php-source extract \
    && mkdir -p /usr/src/php/ext/redis \
    && tar -xzf /tmp/redis.tgz -C /usr/src/php/ext/redis --strip-components=1 \
    && docker-php-ext-install -j2 redis \
    && docker-php-source delete \
    && php -r 'exit(extension_loaded("redis") ? 0 : 1);'

# Composer binary comes from the official composer image (via the
# `composer-bin` stage) to avoid re-running an installer script on every build.
COPY --from=composer-bin /usr/bin/composer /usr/bin/composer

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-heartbeat.ini
COPY docker/php/php-fpm.conf /usr/local/etc/php-fpm.d/zz-heartbeat.conf
COPY docker/php/entrypoint.sh /usr/local/bin/heartbeat-entrypoint
RUN chmod +x /usr/local/bin/heartbeat-entrypoint

RUN addgroup -g "${APP_GID}" "${APP_USER}" \
    && adduser -D -u "${APP_UID}" -G "${APP_USER}" -s /bin/bash "${APP_USER}"

WORKDIR /var/www/html

# `tini` reaps zombies and forwards SIGTERM cleanly (matters most for the
# queue/scheduler workers that should drain on shutdown).
ENTRYPOINT ["/sbin/tini", "--", "/usr/local/bin/heartbeat-entrypoint"]
CMD ["php-fpm", "-F"]

EXPOSE 9000

HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
    CMD SCRIPT_NAME=/_ping SCRIPT_FILENAME=/_ping REQUEST_METHOD=GET \
        cgi-fcgi -bind -connect 127.0.0.1:9000 || exit 1

# -----------------------------------------------------------------------------
# composer-prod — vendor/ without dev dependencies (used by app-prod & ci)
# -----------------------------------------------------------------------------
# NOTE: we deliberately keep `--no-scripts` (post-install scripts like
# package:discover need the app source, which is not in this stage) but DROP
# `--no-autoloader` so the resulting vendor/ tree actually contains
# vendor/autoload.php. The autoloader is regenerated with --optimize in the
# `app-prod` stage once the source has been copied in.
FROM base AS composer-prod
WORKDIR /app
RUN --mount=type=cache,target=/root/.composer/cache,sharing=locked \
    --mount=type=bind,source=composer.json,target=composer.json \
    --mount=type=bind,source=composer.lock,target=composer.lock \
    composer install \
        --no-dev \
        --prefer-dist \
        --no-progress \
        --no-scripts

# -----------------------------------------------------------------------------
# composer-dev — vendor/ with dev dependencies (used by app-dev & ci)
# -----------------------------------------------------------------------------
FROM base AS composer-dev
WORKDIR /app
RUN --mount=type=cache,target=/root/.composer/cache,sharing=locked \
    --mount=type=bind,source=composer.json,target=composer.json \
    --mount=type=bind,source=composer.lock,target=composer.lock \
    composer install \
        --prefer-dist \
        --no-progress \
        --no-scripts

# -----------------------------------------------------------------------------
# node-runtime — pinned Node image, reused by every Node-flavored stage and as
# the source for the Node binaries we copy into `app-dev`.
# -----------------------------------------------------------------------------
FROM node:${NODE_VERSION}-alpine AS node-runtime

# -----------------------------------------------------------------------------
# node-deps — node_modules cache (only Node lives here; no PHP)
# -----------------------------------------------------------------------------
FROM node-runtime AS node-deps
WORKDIR /app
RUN --mount=type=cache,target=/root/.npm,sharing=locked \
    --mount=type=bind,source=package.json,target=package.json \
    --mount=type=bind,source=package-lock.json,target=package-lock.json \
    npm ci --ignore-scripts --no-audit --no-fund

# -----------------------------------------------------------------------------
# frontend-build — Vite production assets
# -----------------------------------------------------------------------------
FROM node-runtime AS frontend-build
WORKDIR /app
COPY --from=node-deps /app/node_modules ./node_modules
COPY . .
# app.css pulls Flux's stylesheet + blade stubs straight out of vendor/
# (`@import '../../vendor/livewire/flux/dist/flux.css'`), but vendor/ is
# .dockerignored, so overlay the production vendor tree before Vite runs.
COPY --from=composer-prod /app/vendor ./vendor
RUN --mount=type=cache,target=/app/node_modules/.cache,sharing=locked \
    npm run build

# -----------------------------------------------------------------------------
# app-dev — what `docker compose up` boots locally
# -----------------------------------------------------------------------------
FROM base AS app-dev

# Bring in the node binaries so engineers can run `npm run dev` inside the
# container without us needing a sidecar service. Copying from the pinned
# `node-runtime` stage (instead of a parameterized image reference) lets
# BuildKit resolve the source without re-declaring ARG NODE_VERSION here.
COPY --from=node-runtime /usr/local/bin/node /usr/local/bin/
COPY --from=node-runtime /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -sf /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -sf /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

# Seed the bind-mounted vendor/node_modules volumes with sane defaults so the
# first `compose up` works even before the host has run composer/npm.
COPY --from=composer-dev --chown=heartbeat:heartbeat /app/vendor /var/www/html/vendor
COPY --from=node-deps --chown=heartbeat:heartbeat /app/node_modules /var/www/html/node_modules

ENV APP_ENV=local \
    APP_DEBUG=true \
    PHP_OPCACHE_VALIDATE_TIMESTAMPS=1

USER heartbeat

# -----------------------------------------------------------------------------
# ci — same as app-dev but runs as root (CI runners frequently need it)
# -----------------------------------------------------------------------------
FROM base AS ci

COPY --from=composer-dev /app/vendor /var/www/html/vendor
COPY --chown=root:root . /var/www/html

ENV APP_ENV=testing \
    PHP_OPCACHE_VALIDATE_TIMESTAMPS=1

CMD ["php", "artisan", "test", "--compact"]

# -----------------------------------------------------------------------------
# app-frankenphp — single HTTP container for Azure Container Apps.
#
# Unlike app-prod (php-fpm on :9000, fronted by a separate web server), this
# stage serves HTTP directly via FrankenPHP in *classic* mode (one process,
# one port) so it can sit behind Container Apps' ingress with no sidecar.
#
# IMPORTANT: FrankenPHP's project root is /app (NOT /var/www/html). Every
# path-dependent concern — the Azure Files upload mount, storage writability —
# uses /app/storage/...
#
# `SERVER_NAME=:8080` makes Caddy bind plain HTTP on :8080 and disables the
# automatic HTTPS it would otherwise attempt for a real hostname (TLS is
# terminated upstream at the Container Apps ingress). The default entrypoint
# runs `frankenphp run` with the bundled Caddyfile, which serves php_server
# from {$SERVER_ROOT:-/app/public} — i.e. classic mode, not worker mode.
# -----------------------------------------------------------------------------
FROM dunglas/frankenphp:1-php8.6-alpine AS app-frankenphp

ENV APP_ENV=production \
    APP_DEBUG=false \
    SERVER_NAME=:8080

# poppler-utils provides `pdftotext`, used to deterministically read SNS receita
# PDFs server-side (no AI) before falling back to the AI parser. The smoke check
# fails the build loudly if the binary is ever missing, rather than silently
# degrading every PDF upload to the AI path at runtime.
RUN apk add --no-cache poppler-utils \
    && command -v pdftotext >/dev/null

# install-php-extensions ships inside the FrankenPHP image. Mirror the runtime
# extension set the app relies on. ext-redis is kept for parity with `base`
# (and a future Redis switch); it is inert under the database cache/queue/session
# drivers this deployment uses.
RUN install-php-extensions \
        bcmath \
        gd \
        intl \
        mbstring \
        opcache \
        pcntl \
        pdo_pgsql \
        pgsql \
        zip \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

RUN --mount=from=redis-source,source=/redis.tgz,target=/tmp/redis.tgz \
    docker-php-source extract \
    && mkdir -p /usr/src/php/ext/redis \
    && tar -xzf /tmp/redis.tgz -C /usr/src/php/ext/redis --strip-components=1 \
    && docker-php-ext-install -j2 redis \
    && docker-php-source delete \
    && php -r 'exit(extension_loaded("redis") ? 0 : 1);'

# Production opcache tuning (timestamp validation off — the image is immutable).
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-heartbeat.ini

WORKDIR /app

# Composer binary so the autoloader can be dumped with the app classes present.
COPY --from=composer-bin /usr/bin/composer /usr/bin/composer

# Application source first…
COPY . /app

# …then overlay the production vendor tree and the built Vite assets.
COPY --from=composer-prod /app/vendor /app/vendor
COPY --from=frontend-build /app/public/build /app/public/build

# Optimized, authoritative autoload; ensure every Laravel writable path exists
# and is writable by the runtime process. Caddy needs /config and /data writable
# too. config:cache is deliberately NOT run here — secrets are injected at
# runtime via Container Apps env, so caching config at build time would freeze
# stale values.
RUN composer dump-autoload --optimize --classmap-authoritative \
    && mkdir -p \
        storage/framework/cache \
        storage/framework/sessions \
        storage/framework/testing \
        storage/framework/views \
        storage/logs \
        storage/app/private \
        storage/app/public \
        bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache /config /data

EXPOSE 8080

# -----------------------------------------------------------------------------
# app-prod — final image with assets + autoload baked in, no source mutation
# -----------------------------------------------------------------------------
FROM base AS app-prod

ENV APP_ENV=production \
    APP_DEBUG=false \
    PHP_OPCACHE_VALIDATE_TIMESTAMPS=0

# Copy application source first…
COPY --chown=heartbeat:heartbeat . /var/www/html

# …then overlay the production vendor and built frontend assets.
COPY --from=composer-prod --chown=heartbeat:heartbeat /app/vendor /var/www/html/vendor
COPY --from=frontend-build --chown=heartbeat:heartbeat /app/public/build /var/www/html/public/build

# Finalize autoload + Laravel caches once everything is in place.
RUN composer dump-autoload --optimize --classmap-authoritative \
    && mkdir -p storage/framework/{cache,sessions,testing,views} storage/logs bootstrap/cache \
    && chown -R heartbeat:heartbeat storage bootstrap/cache

USER heartbeat
