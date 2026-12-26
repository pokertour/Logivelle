<?php

namespace App;

final class RecoveryGuide
{
    /** Commands for the standard Compose stacks. Restore only to a separate destination. */
    public static function commands(string $driver): array
    {
        $prefix = match ($driver) {
            'pgsql' => 'export COMPOSE_FILE=compose.postgres.yaml',
            'mysql', 'mariadb' => 'export COMPOSE_FILE=compose.mariadb.yaml',
            'sqlite' => '',
            default => throw new \InvalidArgumentException,
        };
        $dump = match ($driver) {
            'sqlite' => <<<'BASH'
docker compose run --rm --no-deps -T app sh -ec '
  dir=$(mktemp -d /data/backup.XXXXXXXX)
  php artisan logivelle:backup "$dir/snapshot" >&2
  cat "$dir/snapshot"
  unlink "$dir/snapshot"
  rmdir "$dir"
' > backup.dump
BASH,
            'pgsql' => 'docker compose exec -T db pg_dump -U postgres -Fc logivelle > backup.dump',
            default => <<<'BASH'
docker compose exec -T db sh -ec 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb-dump -uroot --single-transaction --hex-blob logivelle' > backup.dump
BASH,
        };
        $restore = match ($driver) {
            'sqlite' => <<<'BASH'
docker compose run --rm --no-deps -T app sh -ec '
  dir=$(mktemp -d /data/drill.XXXXXXXX)
  cat > "$dir/import.sqlite"
  php artisan logivelle:restore "$dir/import.sqlite" "$dir/restored.sqlite"
  unlink "$dir/import.sqlite"
  echo "$dir/restored.sqlite"
' < backup.dump
BASH,
            'pgsql' => <<<'BASH'
docker compose exec -T db createdb -U postgres logivelle_drill
docker compose exec -T db pg_restore -U postgres --exit-on-error -d logivelle_drill < backup.dump
docker compose exec -T db psql -U postgres -d logivelle_drill -c 'SELECT count(*) FROM events'
BASH,
            default => <<<'BASH'
docker compose exec -T db sh -ec 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb -uroot -e "CREATE DATABASE logivelle_drill"'
docker compose exec -T db sh -ec 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb -uroot logivelle_drill' < backup.dump
docker compose exec -T db sh -ec 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb -uroot logivelle_drill -e "SELECT count(*) FROM events"'
BASH,
        };
        if ($driver !== 'sqlite') {
            $client = $driver === 'pgsql'
                ? 'docker compose exec -T db psql -U postgres -v ON_ERROR_STOP=1 -d logivelle_drill'
                : <<<'BASH'
docker compose exec -T db sh -ec 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb -uroot logivelle_drill'
BASH;
            $restore .= "\n".$client." <<'RESTORE_SQL'\nBEGIN;\n".RestoreState::sql()."\nCOMMIT;\nRESTORE_SQL";
        }
        $begin = "(\nset -euC\numask 077\n".$prefix."\n";

        return [
            'backup' => $begin.<<<'BASH'
test ! -e backup.dump
test ! -e backup.sha256
docker compose stop app
trap 'docker compose start app' EXIT
BASH
                ."\n".$dump."\nsha256sum backup.dump > backup.sha256\n)",
            'restore' => $begin."sha256sum -c backup.sha256\n".$restore."\n)",
        ];
    }
}
