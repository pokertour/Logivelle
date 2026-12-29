#!/usr/bin/env bash
# Exercise historical migrations with today's dependencies on throwaway databases.
set -euo pipefail
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
export APP_ENV=testing DB_CONNECTION=sqlite DB_URL='' APP_CONFIG_CACHE="$tmp/cache.php"
for version in v0.19.0 v0.20.0 v0.22.0 v0.23.0 v0.24.0 v0.25.0 v0.26.0 v0.29.0 v0.32.0 v0.32.2 v0.33.0 v0.34.0 v0.35.0 v0.36.0 v0.37.0 v0.38.0 v0.39.0 v0.40.0 v0.41.0 v0.42.0 v0.43.1 v0.44.0 v0.44.2 v0.45.0 v0.46.0 v0.47.0 v0.48.0 v0.48.2 v0.49.0 v0.50.0; do
    echo "Upgrading $version schema"
    export DB_DATABASE="$tmp/$version.sqlite"
    touch "$DB_DATABASE"
    mkdir "$tmp/$version"
    git archive "$version" database/migrations | tar -xf - -C "$tmp/$version"
    php artisan migrate --realpath --path="$tmp/$version/database/migrations" --force >/dev/null
    php -r '
        $db=new PDO("sqlite:".getenv("DB_DATABASE"));
        $db->exec("INSERT INTO projects(name) VALUES (\x27upgrade\x27)");
        $db->exec("INSERT INTO streams(name,project_id) VALUES (\x27live\x27,1)");
        $db->exec("INSERT INTO issues(stream_id,fingerprint) VALUES (1,\x27demo\x27)");
        $db->exec("INSERT INTO events(issue_id,level,environment,message,payload,received) VALUES(1,\x27info\x27,\x27prod\x27,\x27marker\x27,\x27{}\x27,CURRENT_TIMESTAMP)");'
    # All connections are closed. Preserve a matching database for rollback.
    cp "$DB_DATABASE" "$tmp/pre.sqlite"
    checksum=$(sha256sum "$tmp/pre.sqlite" | cut -d' ' -f1)
    php artisan migrate --force
    php -r '
        $db=new PDO("sqlite:".getenv("DB_DATABASE"));
        if ($db->query("SELECT message FROM events INDEXED BY events_status_window")->fetchColumn() !== "marker"
            || $db->query("PRAGMA foreign_key_check")->fetch() || $db->query("PRAGMA integrity_check")->fetchColumn() !== "ok") exit(1);'
    php -r '
        $db=new PDO("sqlite:".getenv("DB_DATABASE"));
        $db->exec("UPDATE events SET message=\x27post-upgrade\x27");
        if ($db->query("SELECT message FROM events")->fetchColumn() !== "post-upgrade") exit(1);'
    cp "$tmp/pre.sqlite" "$tmp/rollback.sqlite"
    test "$checksum" = "$(sha256sum "$tmp/rollback.sqlite" | cut -d' ' -f1)"
    DB_DATABASE="$tmp/rollback.sqlite" php -r '
        $db=new PDO("sqlite:".getenv("DB_DATABASE"));
        if ($db->query("SELECT message FROM events")->fetchColumn() !== "marker"
            || $db->query("PRAGMA integrity_check")->fetchColumn() !== "ok"
            || $db->query("PRAGMA foreign_key_check")->fetch()) exit(1);'
done
