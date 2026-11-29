#!/usr/bin/env bash
set -e

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "${APP_DIR}"

mkdir -p storage/app/projects storage/app/public

LISTEN_PORT="${PORT:-8000}"
echo "[start] Booting Laravel (PORT=${PORT:-unset}, listen=0.0.0.0:${LISTEN_PORT}, DB_CONNECTION=${DB_CONNECTION:-auto})..."

MIGRATE_ATTEMPTS=0
MAX_MIGRATE_ATTEMPTS=10
until php artisan migrate --force; do
    MIGRATE_ATTEMPTS=$((MIGRATE_ATTEMPTS + 1))
    if [ "${MIGRATE_ATTEMPTS}" -ge "${MAX_MIGRATE_ATTEMPTS}" ]; then
        echo "[start] ERROR: php artisan migrate --force failed after ${MAX_MIGRATE_ATTEMPTS} attempts." >&2
        exit 1
    fi
    echo "[start] Waiting for database before retrying migrations (${MIGRATE_ATTEMPTS}/${MAX_MIGRATE_ATTEMPTS})..." >&2
    sleep 3
done

php artisan storage:link || true
php artisan config:cache
php artisan route:cache
php artisan view:cache

(
    while true; do
        php artisan queue:work --sleep=3 --tries=2 --max-time=3600 || echo "[worker] queue:work exited with status $?; restarting in 2s..." >&2
        sleep 2
    done
) &

echo "[start] Starting HTTP server on 0.0.0.0:${LISTEN_PORT}..."
cd "${APP_DIR}/public"
exec php -S "0.0.0.0:${LISTEN_PORT}" ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
