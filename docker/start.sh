#!/bin/sh
set -eu
: "${APP_KEY:?Set a persistent Laravel APP_KEY}"
if [ "$DB_CONNECTION" = sqlite ]; then
    if [ ! -f "$DB_DATABASE" ]; then
        touch "$DB_DATABASE"
    fi
    chown www-data:www-data /data "$DB_DATABASE"
fi
if [ "$1" = apache2-foreground ]; then
    su -s /bin/sh www-data -c 'php artisan migrate --force'
fi
exec docker-php-entrypoint "$@"
