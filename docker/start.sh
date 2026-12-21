#!/bin/sh
set -eu
: "${APP_KEY:?Set a persistent Laravel APP_KEY}"
case "${APP_URL:-}" in
    https://*) export OCTANE_HTTPS=true SESSION_SECURE_COOKIE=true ;;
esac
mode=$1
if [ "$mode" = web ] || [ "$mode" = standalone ]; then
    mkdir -p /data/archives
    chown www-data:www-data /data /data/archives
    if [ "$DB_CONNECTION" = sqlite ]; then
        touch "$DB_DATABASE"
        for file in "$DB_DATABASE" "$DB_DATABASE"-wal "$DB_DATABASE"-shm "$DB_DATABASE"-journal; do
            if [ -f "$file" ]; then chown www-data:www-data "$file"; fi
        done
    fi
    su-exec www-data php artisan migrate --force
    export LOGIVELLE_OAUTH_KEYS=/data/oauth
    mkdir -p "$LOGIVELLE_OAUTH_KEYS"
    chown www-data:www-data "$LOGIVELLE_OAUTH_KEYS"
    chmod 700 "$LOGIVELLE_OAUTH_KEYS"
    if [ ! -e /data/oauth/oauth-private.key ]; then su-exec www-data php artisan passport:keys --length=3072; fi
    set -- php artisan octane:frankenphp --host=0.0.0.0 --port=8000 --workers="${OCTANE_WORKERS:-1}" --max-requests=500
fi
if [ "$mode" = standalone ]; then
    su-exec www-data "$@" &
    web=$!
    su-exec www-data php artisan schedule:work &
    scheduler=$!
    stop() {
        kill "$web" "$scheduler" 2>/dev/null || true
        wait || true
    }
    trap 'stop; exit 0' TERM INT
    wait -n || true
    stop
    exit 1
fi
exec su-exec www-data "$@"
