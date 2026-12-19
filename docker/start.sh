#!/bin/sh
set -eu
: "${APP_KEY:?Set a persistent Laravel APP_KEY}"
case "${APP_URL:-}" in
    https://*) export OCTANE_HTTPS=true SESSION_SECURE_COOKIE=true ;;
esac
if [ "$1" = web ]; then
    mkdir -p /data/archives
    chown www-data:www-data /data /data/archives
    if [ "$DB_CONNECTION" = sqlite ]; then
        touch "$DB_DATABASE"
        for file in "$DB_DATABASE" "$DB_DATABASE"-wal "$DB_DATABASE"-shm "$DB_DATABASE"-journal; do
            if [ -f "$file" ]; then chown www-data:www-data "$file"; fi
        done
    fi
    su-exec www-data php artisan migrate --force
    set -- php artisan octane:frankenphp --host=0.0.0.0 --port=8000 --workers="${OCTANE_WORKERS:-1}" --max-requests=500
fi
exec su-exec www-data "$@"
