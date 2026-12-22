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

# Install MMDBs after the Octane worker has started. Verify HTTP ingestion
# sees the same volume and permissions as the command-line installer.
import urllib.request
from pathlib import Path

artisan(r"""
if (!is_dir("/data/geo") || !is_writable("/data/geo") || (fileperms("/data/geo") & 0777) !== 0700) exit(1);
""")
for edition in ('city', 'asn'):
    artisan(r'''
if (config("instance.geo") !== "/data/geo") exit(1);
$file = tempnam("/tmp", "fixture");
file_put_contents($file, stream_get_contents(STDIN));
App\Geo::install($file);
unlink($file);
''', Path(f'tests/Fixtures/geo/{edition}.mmdb').read_bytes())

token = secrets.token_hex(32)
artisan(r'''
App\Instance::put("geo",["enabled"=>true]);
DB::table("streams")->insert(["name"=>"geo","project_id"=>DB::table("projects")->value("id"),
    "digest"=>hash("sha256",stream_get_contents(STDIN)),"geo_path"=>"context.ip"]);
''', token.encode())
request = urllib.request.Request('http://127.0.0.1:8080/api/v1/events',
    data=json.dumps({'message':'geo-check', 'level':'info','context':{'ip':'89.160.20.128'}}).encode(),
    headers={'Authorization':'Bearer '+token,'Content-Type':'application/json'})
with urllib.request.urlopen(request, timeout=10) as response:
    assert response.status == 201
artisan(r'''
$fields=json_decode(DB::table("events")->where("message","geo-check")->value("facets"),true);
if (($fields["geo.country_code"]??null)!=="SE" || ($fields["geo.asn"]??null)!=="AS29518") exit(1);
''')

# Simulate a previous install performed by root and repair it without a download.
subprocess.run(['docker','compose','exec','-T','-u','root','app','sh','-ec',
    'chown root:root /data/geo /data/geo/GeoLite2-*.mmdb && sh /app/docker/geo-permissions.sh'],check=True)
subprocess.run(['docker','compose','exec','-T','-u','www-data','app','php','artisan','geo:status'],check=True)
