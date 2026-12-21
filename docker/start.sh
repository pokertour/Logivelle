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
    case "${REDIS_ENABLED:-false}" in
        true)
            mkdir -p /run/logivelle /var/lib/redis
            chown redis:www-data /run/logivelle
            chmod 750 /run/logivelle
            # Reuse the dedicated queue volume from the previous Redis service.
            chown -R redis:redis /var/lib/redis
            chmod 700 /var/lib/redis
            services="redis web scheduler worker"
            ;;
        false) services="web scheduler worker" ;;
        *) echo "REDIS_ENABLED must be true or false" >&2; exit 64 ;;
    esac
    for service in $services; do
        mkdir -p "/etc/services.d/$service"
        printf '#!/bin/sh\nexec /app/docker/service %s\n' "$service" > "/etc/services.d/$service/run"
        chmod 755 "/etc/services.d/$service/run"
    done
    export S6_SERVICES_GRACETIME=65000 S6_BEHAVIOUR_IF_STAGE2_FAILS=2
    exec /init
fi
exec su-exec www-data "$@"
