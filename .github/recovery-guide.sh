#!/usr/bin/env bash
# Run the exact admin snippets against disposable Compose projects in GitHub CI.
set -euo pipefail
[[ ${GITHUB_ACTIONS:-} == true ]]
case "$1" in
    sqlite) driver=sqlite ;;
    postgres) driver=pgsql ;;
    mariadb) driver=mariadb ;;
    *) exit 1 ;;
esac
test ! -e backup.dump
test ! -e backup.sha256
for step in backup restore; do
    php -r 'require "vendor/autoload.php"; echo App\RecoveryGuide::commands($argv[1])[$argv[2]];' "$driver" "$step" | bash
done
test -s backup.dump
mv backup.dump "$RUNNER_TEMP/$driver.dump"
mv backup.sha256 "$RUNNER_TEMP/$driver.sha256"
docker compose up -d --wait --wait-timeout 120
