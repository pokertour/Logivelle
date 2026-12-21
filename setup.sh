#!/bin/sh
# Generate a private Compose configuration once, in the installation directory.
set -eu
umask 077
case ${1:-} in
    sqlite) file=compose.yaml ;;
    postgres|mariadb) file=compose.$1.yaml ;;
    *) echo "Usage: sh setup.sh sqlite|postgres|mariadb https://logs.example.org" >&2; exit 64 ;;
esac
[ "$#" = 2 ] && printf '%s\n' "$2" | LC_ALL=C grep -Eq '^https?://[[:alnum:]][[:alnum:].-]*(:[0-9]{1,5})?/?$' && [ "$(printf '%s' "$2" | wc -l)" -eq 0 ] || {
    echo 'Supply an HTTP or HTTPS origin without a path.' >&2; exit 64
}
[ -f "$file" ] || { echo "Missing $file in this directory." >&2; exit 1; }
[ ! -e .env ] && [ ! -L .env ] || { echo 'Existing .env preserved. Keep its credentials when upgrading.' >&2; exit 1; }
tmp=$(mktemp ./.env.XXXXXXXX)
trap 'rm -f "$tmp"' EXIT
key=$(openssl rand -base64 32)
printf 'COMPOSE_FILE=%s\nAPP_URL=%s\nAPP_KEY=base64:%s\n' "$file" "${2%/}" "$key" > "$tmp"
if [ "$1" != sqlite ]; then
    password=$(openssl rand -hex 32)
    admin=$(openssl rand -hex 32)
    printf 'DB_PASSWORD=%s\nDB_ADMIN_PASSWORD=%s\n' "$password" "$admin" >> "$tmp"
fi
ln "$tmp" .env
echo "Created .env for $file. Back it up and run docker compose up -d --wait."
