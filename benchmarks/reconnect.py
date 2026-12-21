"""Run only against a fresh loopback server and throwaway SQLite database."""
import concurrent.futures
import hashlib
import json
import os
import secrets
import signal
import socket
import sqlite3
import statistics
import subprocess
import tempfile
import threading
import time
import urllib.request

def replay(url, keys):
    barrier = threading.Barrier(50, timeout=30)

    def send(i):
        def post(endpoint, data):
            req = urllib.request.Request(url+"/api/v1/agents/"+endpoint, json.dumps(data).encode(),
                 {"Authorization":"Bearer "+keys[i], "Content-Type":"application/json"})
            with urllib.request.urlopen(req, timeout=60) as response:
                return json.load(response)
        barrier.wait()
        start = time.monotonic()
        result = post("sync", dict(version="0.13.0", sources=["demo"], queued=50, dropped=0))
        route = result["routes"][0]["id"]
        if route != i+1:
            raise RuntimeError("Incorrect route")
        body = dict(delivery_id=secrets.token_hex(16), logs=[f"event {i} {j}" for j in range(50)])
        for _ in range(2):
            post(f"{route}/logs/batch", body)
        return time.monotonic()-start

    with concurrent.futures.ThreadPoolExecutor(50) as pool:
        times = sorted(pool.map(send, range(50)))
    print("50 clients, 2500 submitted events, 50 retries, p50 %.2fs p95 %.2fs max %.2fs" %
          (statistics.median(times), times[47], times[-1]))


if __name__ == "__main__":
    with tempfile.TemporaryDirectory() as folder:
        path = folder + "/reconnect.sqlite"
        env = dict(os.environ, APP_ENV="testing", APP_DEBUG="false", REDIS_ENABLED="false", DB_DATABASE=path,
                   DB_CONNECTION="sqlite", DB_URL="", CACHE_STORE="database", QUEUE_CONNECTION="database",
                   PHP_CLI_SERVER_WORKERS="4", APP_CONFIG_CACHE=folder+"/config.php")
        db = sqlite3.connect(path)
        subprocess.run(["php", "artisan", "migrate", "--force"], env=env, check=True, stdout=subprocess.DEVNULL)
        db.execute("INSERT INTO projects(name,quota) VALUES('recovery',10000)")
        db.execute("INSERT INTO streams(name,project_id) VALUES('batch',1)")
        keys = [secrets.token_hex(32) for i in range(50)]
        for i, key in enumerate(keys, 1):
            db.execute("INSERT INTO agents(name,digest) VALUES(?,?)", (str(i), hashlib.sha256(key.encode()).hexdigest()))
            db.execute("INSERT INTO agent_routes(agent_id,stream_id,source) VALUES(?,1,'demo')", (i,))
        db.commit()
        with socket.socket() as sock:
            sock.bind(("127.0.0.1", 0))
            port = sock.getsockname()[1]
        url = f"http://127.0.0.1:{port}"
        server = subprocess.Popen(["php","-S",f"127.0.0.1:{port}","-t","public"], env=env,
                                  start_new_session=True, stderr=subprocess.DEVNULL)
        try:
            for _ in range(100):
                if server.poll() is not None:
                    raise RuntimeError("Server stopped")
                try:
                    with urllib.request.urlopen(url+"/api/v1/health",timeout=1):
                        break
                except OSError:
                    time.sleep(.1)
            replay(url, keys)
            counts = db.execute("SELECT COUNT(*),COUNT(DISTINCT message) FROM events").fetchone()
            if counts != (2500, 2500):
                raise RuntimeError(counts)
        finally:
            if server.poll() is None:
                os.killpg(server.pid, signal.SIGTERM)
            server.wait()
            db.close()
