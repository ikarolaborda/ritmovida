#!/usr/bin/env bash
# Heartbeat container entrypoint.
#
# In local/dev (APP_ENV=local or empty) we bootstrap the bind-mounted source:
#   - install composer + npm deps if vendor/node_modules are empty
#   - generate APP_KEY when missing
#   - make storage/bootstrap writable
#
# In any other environment we trust the image to be ready and just exec the CMD.

set -euo pipefail

APP_PATH="${APP_PATH:-/var/www/html}"
APP_ENV_RUNTIME="${APP_ENV:-production}"

is_local() {
    case "${APP_ENV_RUNTIME}" in
        local|dev|development|testing) return 0 ;;
        *) return 1 ;;
    esac
}

ensure_writable_storage() {
    if [ -d "${APP_PATH}/storage" ]; then
        mkdir -p \
            "${APP_PATH}/storage/framework/cache" \
            "${APP_PATH}/storage/framework/sessions" \
            "${APP_PATH}/storage/framework/testing" \
            "${APP_PATH}/storage/framework/views" \
            "${APP_PATH}/storage/logs" \
            "${APP_PATH}/bootstrap/cache" || true

        # Best-effort: we may not be root, so swallow errors.
        chmod -R ug+rwX "${APP_PATH}/storage" "${APP_PATH}/bootstrap/cache" 2>/dev/null || true
    fi
}

bootstrap_dev_dependencies() {
    if [ ! -f "${APP_PATH}/composer.json" ]; then
        return
    fi

    # vendor/ may exist (e.g. seeded from a stale named volume) but be missing
    # vendor/autoload.php — treat that as "not installed".
    if [ ! -f "${APP_PATH}/vendor/autoload.php" ]; then
        if [ -d "${APP_PATH}/vendor" ] && [ -n "$(ls -A "${APP_PATH}/vendor" 2>/dev/null)" ]; then
            echo "[heartbeat-entrypoint] vendor/ present but autoload.php missing — running composer install"
        else
            echo "[heartbeat-entrypoint] vendor/ empty — running composer install"
        fi
        (cd "${APP_PATH}" && composer install --no-interaction --prefer-dist)
    fi

    if [ -f "${APP_PATH}/package.json" ] \
       && { [ ! -d "${APP_PATH}/node_modules" ] || [ -z "$(ls -A "${APP_PATH}/node_modules" 2>/dev/null)" ]; }; then
        echo "[heartbeat-entrypoint] node_modules/ empty — running npm ci"
        (cd "${APP_PATH}" && npm ci --no-audit --no-fund) || true
    fi
}

ensure_app_key() {
    if [ ! -f "${APP_PATH}/.env" ] && [ -f "${APP_PATH}/.env.example" ]; then
        echo "[heartbeat-entrypoint] .env missing — copying from .env.example"
        cp "${APP_PATH}/.env.example" "${APP_PATH}/.env"
    fi

    if [ -f "${APP_PATH}/.env" ] && ! grep -q '^APP_KEY=base64:' "${APP_PATH}/.env"; then
        echo "[heartbeat-entrypoint] APP_KEY missing — generating"
        (cd "${APP_PATH}" && php artisan key:generate --force) || true
    fi
}

if is_local; then
    ensure_writable_storage
    bootstrap_dev_dependencies
    ensure_app_key
fi

exec "$@"
