#!/bin/sh
set -eu
: "${APP_KEY:?Set a persistent Laravel APP_KEY}"
case "${APP_URL:-}" in
    https://*) export OCTANE_HTTPS=true SESSION_SECURE_COOKIE=true ;;
esac
mode=${1:-standalone}
if [ "$mode" = standalone ]; then
    # Ignore obsolete settings left by split worker and Redis deployments.
    export SESSION_DRIVER=database CACHE_STORE=database QUEUE_CONNECTION=database
    if [ "${REDIS_ENABLED:-false}" = true ]; then
        unset REDIS_URL REDIS_USERNAME REDIS_PASSWORD
        export REDIS_CLIENT=phpredis REDIS_HOST=/run/logivelle/redis.sock REDIS_PORT=0
    fi
fi
if [ "$mode" = web ] || [ "$mode" = standalone ]; then
    case "$DB_CONNECTION" in
        sqlite) driver=sqlite ;;
        pgsql) driver=pgsql ;;
        mariadb|mysql) driver=mysql ;;
        *) echo "Logivelle: unsupported DB_CONNECTION. Choose sqlite, pgsql or mariadb." >&2; exit 64 ;;
    esac
    if ! php -r 'exit(in_array($argv[1], PDO::getAvailableDrivers(), true) ? 0 : 1);' "$driver"; then
        echo "Logivelle: PHP driver pdo_$driver missing. Pull the matching GHCR image and recreate app." >&2
        exit 78
    fi
    mkdir -p /data/archives
    chown www-data:www-data /data /data/archives
    sh /app/docker/geo-permissions.sh || echo "Logivelle: cannot prepare /data/geo. Check volume ownership and mount permissions." >&2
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
