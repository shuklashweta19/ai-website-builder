#!/usr/bin/env bash
set -e

mkdir -p storage/app/projects storage/app/public

php artisan migrate --force
php artisan storage:link || true
php artisan config:cache
php artisan route:cache
php artisan view:cache

(
    while true; do
        php artisan queue:work --sleep=3 --tries=2 --max-time=3600
        sleep 2
    done
) &

exec php artisan serve --host=0.0.0.0 --port="${PORT:-8000}"
