"""Sample the whole disposable app container across two worker recycling cycles."""
import http.client
import json
import subprocess


def usage():
    value = subprocess.check_output(["docker", "compose", "exec", "-T", "app", "cat",
                                     "/sys/fs/cgroup/memory.current"])
    return int(value) / 1048576


samples = []
for step in range(12):
    client = http.client.HTTPConnection("127.0.0.1", 8080, timeout=10)
    for i in range(100):
        client.request("GET", "/api/v1/health")
        response = client.getresponse()
        if response.status != 200 or not json.load(response)["ok"]:
            raise RuntimeError("Octane health failed during recycling")
    client.close()
    samples.append(usage())
    print(f"{100*(step+1)} requests: {samples[-1]:.1f} MiB")
if min(samples[-2:]) > max(samples[:2]) + 64:
    raise RuntimeError("Sustained container growth above 64 MiB after warmup")
