#!/bin/sh
set -eu
if [ -d /run/service/web ]; then
    for service in web scheduler worker; do
        s6-svstat -o up /run/service/"$service" | grep -qx true
    done
    if [ "${REDIS_ENABLED:-false}" = true ]; then
        su-exec www-data redis-cli -s /run/logivelle/redis.sock ping | grep -qx PONG
    fi
fi
exec curl -fsS http://127.0.0.1:8000/api/v1/health
