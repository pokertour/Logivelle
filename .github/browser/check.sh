#!/usr/bin/env bash
# Run from the repository root with built assets. Never use an existing database.
set -euo pipefail
umask 077
dir=$(mktemp -d)
cleanup() {
    if [[ -n ${server:-} ]]; then kill "$server" 2>/dev/null || true; wait "$server" || true; fi
    rm -rf "$dir"
}
trap cleanup EXIT
export DB_CONNECTION=sqlite DB_DATABASE="$dir/browser.sqlite" DB_URL='' APP_CONFIG_CACHE="$dir/config.php"
export APP_ENV=production APP_DEBUG=false APP_KEY="base64:$(openssl rand -base64 32)"
export SESSION_DRIVER=database SESSION_ENCRYPT=true SESSION_SECURE_COOKIE=false SESSION_DOMAIN=null
export CACHE_STORE=database QUEUE_CONNECTION=database MAIL_MAILER=array LOG_CHANNEL=stderr
export APP_URL=$(php -r '$s=stream_socket_server("tcp://127.0.0.1:0");echo "http://".stream_socket_get_name($s,false);')
export BROWSER_PASSWORD=$(openssl rand -hex 24)
export BROWSER_AGENT=$(openssl rand -hex 32)
export BROWSER_STREAM=$(openssl rand -hex 32)
touch "$DB_DATABASE"
php artisan migrate --force >/dev/null
php artisan logivelle:doctor --bootstrap
printf 'operator@example.org\n%s\n' "$BROWSER_PASSWORD" | php artisan logivelle:user --admin >/dev/null
php -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    if (DB::connection()->getDatabaseName() !== getenv("DB_DATABASE") || !App\Models\User::where("admin",true)->exists()) exit(1);
    DB::table("agents")->insert(["name"=>"docker-demo","digest"=>hash("sha256",getenv("BROWSER_AGENT"))]);
    $id=DB::table("projects")->insertGetId(["name"=>"Browser checkout"]);
    DB::table("streams")->insert(["project_id"=>$id,"name"=>"Docker","preset"=>"json","digest"=>hash("sha256","sample-".getenv("BROWSER_STREAM"))]);
    DB::table("streams")->insert(["project_id"=>$id,"name"=>"Browser stream","native_rules"=>json_encode(["ip"=>"context.ip"] + App\NativeRules::EMPTY_RULES),"digest"=>hash("sha256",getenv("BROWSER_STREAM"))]);'
php -S "${APP_URL#http://}" -t public > "$dir/server.log" 2>&1 &
server=$!
for i in {1..50}; do
    kill -0 "$server"
    if curl -fs "$APP_URL/api/v1/health" >/dev/null; then break; fi
    sleep .2
done
node .github/browser/journey.cjs
