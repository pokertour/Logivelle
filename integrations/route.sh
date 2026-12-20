#!/usr/bin/env bash
# Usage: bash route.sh security
set -eu
[[ $1 =~ ^[a-z][a-z0-9_]*$ ]] || exit 2
name="LOGIVELLE_KEY_$(printf %s "$1" | tr '[:lower:]' '[:upper:]')"
key=$(printenv "$name") || { echo "Missing $name" >&2; exit 1; }
test -n "$key" || exit 1
curl --fail-with-body --max-time 5 "$LOGIVELLE_URL/api/v1/events" \
  -H "Authorization: Bearer $key" \
  -H 'Content-Type: application/json' \
  -d '{"message":"Logivelle connection test","level":"info"}'
