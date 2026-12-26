#!/usr/bin/env bash
# Run only against the disposable Compose databases created by Docker GHCR.
set -euo pipefail
[[ ${GITHUB_ACTIONS:-} == true ]]
token=$(openssl rand -hex 32)
route=$(docker compose exec -T -u www-data -e "DRILL_TOKEN=$token" app php -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $project = DB::table("projects")->insertGetId(["name"=>"Restore drill"]);
    $stream = DB::table("streams")->insertGetId(["project_id"=>$project,"name"=>"drill"]);
    $agent = DB::table("agents")->insertGetId(["name"=>"drill","digest"=>hash("sha256",getenv("DRILL_TOKEN"))]);
    echo DB::table("agent_routes")->insertGetId(["agent_id"=>$agent,"stream_id"=>$stream,"source"=>"drill"]);')
[[ $route =~ ^[0-9]+$ ]]
send() {
    curl -fsS --max-time 30 -H "Authorization: Bearer $token" -H 'Content-Type: application/json' \
        -d '{"delivery_id":"0123456789abcdef0123456789abcdef","logs":["restore-marker"]}' \
        "http://127.0.0.1:8080/api/v1/agents/$route/logs/batch" | grep -q '"accepted":1'
}
send &
first=$!
send
wait "$first"
# Lose the database between attempts, then restart the app and replay the same receipt.
docker compose stop db
if curl -fsS --max-time 12 -H "Authorization: Bearer $token" -H 'Content-Type: application/json' \
    -d '{"delivery_id":"0123456789abcdef0123456789abcdef","logs":["restore-marker"]}' \
    "http://127.0.0.1:8080/api/v1/agents/$route/logs/batch" >/dev/null; then
    echo "Unexpected acknowledgement during database outage" >&2
    exit 1
fi
docker compose up -d --wait --wait-timeout 120 db
docker compose restart app
docker compose up -d --wait --wait-timeout 180
send
docker compose exec -T -u www-data app php artisan logivelle:compact
docker compose stop app
# Restore into an independent database, then check the compressed payload and receipt.
docker compose exec -T db sh -es <<'SH'
umask 077
file=$(mktemp)
trap 'rm -f "$file"' EXIT
if [ -n "${POSTGRES_DB:-}" ]; then
    pg_dump -U postgres -Fc logivelle > "$file"
    createdb -U postgres drill_restore
    pg_restore -U postgres --exit-on-error -d drill_restore "$file"
    query() { psql -U postgres -d drill_restore -At -v ON_ERROR_STOP=1 -c "$1"; }
    hash="encode(sha256(body),'hex')"
else
    export MYSQL_PWD="$MARIADB_ROOT_PASSWORD"
    mariadb-dump -uroot --single-transaction --hex-blob logivelle > "$file"
    mariadb -uroot -e 'CREATE DATABASE drill_restore'
    mariadb -uroot drill_restore < "$file"
    query() { mariadb -uroot -BN drill_restore -e "$1"; }
    hash="sha2(body,256)"
fi
test "$(query "select count(*) from events e join issues i on e.issue_id=i.id where e.block_id is not null and i.summary='restore-marker'")" = 1
test "$(query "select count(*) from delivery_receipts where accepted=1")" = 1
test "$(query "select count(*) from log_blocks where checksum=$hash")" = 1
SH
