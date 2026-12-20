import json
import os
import re
import subprocess
from pathlib import Path


def send(message, level="info", stream=None):
    if stream is not None and not re.fullmatch("[a-z][a-z0-9_]*", stream):
        return False
    token = os.getenv("LOGIVELLE_KEY" + ("_" + stream.upper() if stream else ""), "")
    origin = os.getenv("LOGIVELLE_URL", "")
    if not token or re.search(r"[\r\n]", token + origin):
        return False
    try:
        body = json.dumps(dict(message=message, level=level, environment=os.getenv("APP_ENV","production")))
        result = subprocess.run(["bash", Path(__file__).with_name("send.sh"), stream or "__DEFAULT__"],
                                input=(token + "\n" + origin + "\n" + body).encode(),
                                timeout=10, capture_output=True)
        return result.returncode == 0
    except (OSError, ValueError, TypeError, subprocess.TimeoutExpired):
        return False
