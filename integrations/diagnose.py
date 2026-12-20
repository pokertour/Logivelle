"""Check the sender's network path without following redirects."""
import argparse
import getpass
import http.client
import json
import os
import socket
import sys
import uuid
from urllib.parse import urlsplit

parser = argparse.ArgumentParser()
parser.add_argument("--send", action="store_true", help="send one info event")
args = parser.parse_args()
url = urlsplit(os.getenv("LOGIVELLE_URL", ""))
if not url.hostname or url.username or url.password or url.path.strip("/") or url.query or url.fragment:
    sys.exit("Set LOGIVELLE_URL to the instance origin.")
secure = url.scheme == "https"
if not secure and not (url.scheme == "http" and url.hostname in ("localhost", "127.0.0.1", "::1")):
    sys.exit("HTTPS required outside localhost.")
client = http.client.HTTPSConnection if secure else http.client.HTTPConnection
stage = "DNS"
try:
    socket.getaddrinfo(url.hostname, url.port or (443 if secure else 80))
    print("DNS OK")
    stage = "TCP/TLS"
    conn = client(url.hostname, url.port, timeout=6)
    conn.connect()
    print("TLS verified" if secure else "Loopback HTTP")
    stage = "Health"
    conn.request("GET", "/api/v1/health", headers={"Accept": "application/json"})
    response = conn.getresponse()
    print("Health HTTP", response.status)
    if (response.status != 200 or response.headers.get_content_type() != "application/json"
            or json.loads(response.read(4096)) != {"ok": True}):
        sys.exit("Unexpected health response. Check reverse proxy access and routing.")
    conn.close()
    if args.send:
        stage = "Event"
        key = os.getenv("LOGIVELLE_KEY") or getpass.getpass("Stream key: ")
        if not key or not key.isascii() or not key.isprintable():
            sys.exit("Invalid key format.")
        marker = uuid.uuid4().hex
        conn.request("POST", "/api/v1/events", json.dumps({
            "message": "Logivelle connection test", "level": "info", "request_id": marker
        }), {"Authorization": "Bearer " + key, "Content-Type": "application/json", "Accept": "application/json"})
        response = conn.getresponse()
        print("Event HTTP", response.status)
        if response.status != 201 or response.headers.get_content_type() != "application/json":
            sys.exit("Check proxy, key, format and quota in Ingestion diagnostics.")
        result = json.loads(response.read(4096))
        if result.get("accepted") != 1 or result.get("excluded") != 0:
            sys.exit("Test event excluded or unconfirmed.")
        print("Accepted. Search request ID:", marker)
except (OSError, ValueError, http.client.HTTPException, AttributeError) as error:
    sys.exit(stage + " failed: " + type(error).__name__)
