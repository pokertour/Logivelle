# Ingestion security

Use HTTPS end to end or protect the private hop after a trusted TLS gateway. Back up the database, upgrade all server replicas and run migrations before enrolling hosts. Do not mix server versions or roll back binaries against a migrated database. Older code does not enforce these policies. Keep the scheduler running for nonce cleanup. PHP requires ext-sodium.

## Migrate one stream at a time

1. Install [Agent 0.5.0](https://github.com/pokertour/Logivelle-Agent#signed-enrollment-and-migration) manually once, including python3-cryptography for systemd. Preserve the buffer volume. Remote updates resume with this supervisor.
2. In Administration → Agents rotate the existing host key, replace agent.key and restart within one hour. Rotation revokes the old credential immediately. New agents receive a single-use token on creation. Protect it until first use. Check the fingerprint printed by the local service against the admin panel. If it differs, revoke immediately. Existing routes survive rotation.
3. Check a new event in the drawer. The IP, agent ID, authentication and public-key SHA-256 come from the server. They expire with the event. Older events have no such proof. Sender-supplied hostnames, timestamps and message contents remain claims. A compromised host can sign inaccurate logs.
4. Choose the stream in **Parsing & storage → Ingestion security**. Apply signed mode and enable managed agents only for streams without direct senders. Verify another delivery. If direct integrations share the stream, migrate them all first or use separate streams. Standard mode accepts bearer credentials, including legacy agents. Enrolled agents always sign. Signed mode requires an enrolled agent or a stream token plus the configured Ed25519 signature. Strict adds a verified client certificate matching one SHA-256 pin per stream. IP filters apply to all modes. Restrictions apply to stream traffic including heartbeats and deployments. Agent control sync is authenticated independently.
5. Rotate direct bearer credentials under stream settings. Security policy sets their lifetime on creation or renewal. Rotate the signing key separately by replacing the public key. If a sender is compromised, revoke both. Review Administration → Security for rejected requests. Repeated alerts are grouped per reason and target for five minutes. Stream-specific failures notify application and instance administrators in the inbox. Unknown credentials cannot be attributed to an application.

## TLS gateway and Pangolin

By default IP filtering sees the socket peer. Forwarded headers do not establish identity. Native mTLS requires server variables SSL_CLIENT_VERIFY=SUCCESS and SSL_CLIENT_CERT containing the verified client PEM certificate. For a trusted gateway configure LOGIVELLE_INGEST_PROXIES with a narrow comma-separated list of directly connected addresses or CIDRs and LOGIVELLE_INGEST_PROXY_SECRET with an independent random secret (e.g. openssl rand -hex 32). Restart the server. The gateway must strip incoming copies and overwrite these headers for stream endpoints.

| Header | Value supplied by the gateway |
| --- | --- |
| X-Logivelle-Proxy | Shared secret, at least 32 characters |
| X-Logivelle-Client-IP | Actual client address verified by the gateway |
| X-Logivelle-Client-SHA256 | Only after client CA verification, SHA-256 of DER certificate in lowercase hex without separators. Omit otherwise. |

Restrict backend access to the gateway. Protect and redact the shared secret. Preserve Authorization, Content-Type, request paths, exact body bytes and signature headers. Check that the gateway can verify client certificates and set these headers before enabling strict mode. If Pangolin cannot do this, use a dedicated mTLS ingress or keep signed mode. Verify the configured pin locally with openssl x509 -in client.pem -outform DER | openssl dgst -sha256. Coordinate certificate rotation with the pin change.

## Direct PHP / Laravel integration

Generate a separate Ed25519 signing pair per stream on the sender. Store the base64 secret in a secret manager and put only the lowercase public key in Logivelle. Run this once in a private directory outside the web root with no existing sender.key file.

~~~php
umask(0077);
$pair = sodium_crypto_sign_keypair();
$file = fopen('sender.key', 'xb');
if (!$file) throw new RuntimeException('Cannot create sender.key');
fwrite($file, base64_encode(sodium_crypto_sign_secretkey($pair)));
fclose($file);
echo bin2hex(sodium_crypto_sign_publickey($pair)), PHP_EOL;
~~~

For each request, sign the exact transmitted bytes. The message consists of eight UTF-8 fields separated by LF with no trailing newline. Use the actual path without a query string, the exact content type and a new random nonce for every retry. A signed request requires a Unix timestamp within 120 seconds. A repeated nonce for the same key returns HTTP 409. This is replay protection, not exactly-once delivery.

~~~php
use Illuminate\Support\Facades\Http;

$path = '/api/v1/events';
$body = json_encode(['message'=>'Signed test', 'level'=>'info'], JSON_THROW_ON_ERROR);
$ts = (string) time();
$nonce = bin2hex(random_bytes(16));
$message = implode("\n", ['logivelle-v1', 'POST', $path, 'application/json',
    hash('sha256', $streamToken), $ts, $nonce, hash('sha256', $body)]);
$signature = sodium_crypto_sign_detached($message, base64_decode($secretBase64, true));
Http::withoutRedirecting()->timeout(5)->withToken($streamToken)->withHeaders([
    'X-Logivelle-Time'=>$ts, 'X-Logivelle-Nonce'=>$nonce,
    'X-Logivelle-Signature'=>bin2hex($signature),
])->withBody($body, 'application/json')->post($httpsOrigin.$path)->throw();
~~~

Load the HTTPS origin, bearer token and signing secret from trusted server configuration. For strict mode provide the client certificate and key through the HTTP client's TLS options. Never send these secrets to a browser.
