"""Invoke only in the disposable SQLite Compose job."""
import hashlib
import json
import os
import secrets
import subprocess
from reconnect import replay

if os.getenv("GITHUB_ACTIONS") != "true":
    raise RuntimeError("CI only")


def artisan(script, data=b""):
    bootstrap = r'''
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (DB::getDriverName() !== "sqlite") exit(1);
'''
    subprocess.run(["docker", "compose", "exec", "-T", "-u", "www-data", "app", "php",
                    "-r", bootstrap + script], input=data, check=True)


keys = [secrets.token_hex(32) for i in range(50)]
artisan('''
if (DB::table("agents")->count() || DB::table("events")->count()) exit(1);
$project = DB::table("projects")->insertGetId(["name"=>"recovery","quota"=>10000]);
$stream = DB::table("streams")->insertGetId(["name"=>"batch","project_id"=>$project]);
foreach (json_decode(stream_get_contents(STDIN)) as $i=>$digest) {
    $id=DB::table("agents")->insertGetId(["name"=>"test".$i,"digest"=>$digest]);
    DB::table("agent_routes")->insert(["agent_id"=>$id,"stream_id"=>$stream,"source"=>"demo"]);
}
''', json.dumps([hashlib.sha256(k.encode()).hexdigest() for k in keys]).encode())
replay("http://127.0.0.1:8080", keys)
artisan('''
if (DB::table("events")->count() !== 2500 || DB::table("events")->distinct()->count("issue_id") !== 2500
    || DB::table("delivery_receipts")->count() !== 50) exit(1);
''')
