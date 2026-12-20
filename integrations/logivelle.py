import http.client
import json
import os
import re
from urllib.parse import urlsplit


def send(message, level="info", stream=None):
    if stream is not None and (not isinstance(stream, str) or not re.fullmatch("[a-z][a-z0-9_]*", stream)):
        return False
    key = os.getenv("LOGIVELLE_KEY" if stream is None else "LOGIVELLE_KEY_" + stream.upper())
    if not key:
        return False
    connection = None
    try:
        url = urlsplit(os.getenv("LOGIVELLE_URL", ""))
        if url.scheme not in ("https", "http") or not url.hostname:
            return False
        client = (http.client.HTTPSConnection if url.scheme == "https"
                  else http.client.HTTPConnection)
        connection = client(url.hostname, url.port, timeout=2)
        connection.request("POST", url.path.rstrip("/") + "/api/v1/events",
                           body=json.dumps({
                               "message": message,
                               "level": level,
                               "environment": os.getenv("APP_ENV", "production"),
                           }), headers={
                               "Authorization": "Bearer " + key,
                               "Content-Type": "application/json",
                           })
        return connection.getresponse().status == 201
    except (OSError, ValueError, TypeError, http.client.HTTPException):
        return False
    finally:
        if connection:
            connection.close()
