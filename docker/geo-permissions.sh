#!/bin/sh
# Only repair the private directory managed by the Docker image.
set -eu
[ "${LOGIVELLE_GEO_ROOT:-/data/geo}" = /data/geo ] || exit 0
[ ! -L /data/geo ] || exit 1
mkdir -p -m 700 /data/geo
cd -P /data/geo
[ "$(pwd -P)" = /data/geo ] || exit 1
chown -h www-data:www-data .
chmod 700 .
for file in GeoLite2-City.mmdb GeoLite2-ASN.mmdb; do
    [ ! -L "$file" ] || continue
    [ -f "$file" ] || continue
    [ "$(stat -c %h "$file")" = 1 ] || continue
    chown -h www-data:www-data "$file"
    chmod 600 "$file"
done
