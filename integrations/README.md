# Send logs from a server

Use **Your first log** on an empty application or **Streams and settings** to create a stream and save its key in the sending application's secret store. Open **Integrations** next to the stream for copyable commands and a receipt check. Each stream has its own key. Do not put keys in frontend JavaScript, mobile binaries or Git.

![Stream setup and test receipt](../docs/images/integrations.png)

> **Choose the sender before copying code.** The examples below use standard Bearer authentication. If even one destination requires signatures, skip to [signed and hybrid setup](#signed-hybrid-and-strict-streams). Changing the stream policy alone will cause unsigned requests to fail. For agent-only streams, use [Logivelle Agent](https://github.com/pokertour/Logivelle-Agent#hybrid-enrollment).

Set LOGIVELLE_URL to the Logivelle origin reachable from the sender (for example https://logs.example.org), without /api/v1. Set LOGIVELLE_KEY to the stream key. For a terminal test in Bash:

```bash
export LOGIVELLE_URL=https://logs.example.org
read -rsp 'Stream key: ' LOGIVELLE_KEY
export LOGIVELLE_KEY
bash integrations/curl.sh
unset LOGIVELLE_KEY
```

Look for HTTP 201 and accepted=1. The visible receipt panel checks every five seconds until a new test arrives. Use **View log** to inspect it or **Check again** to verify the latest UTC receipt of “Logivelle connection test” in that stream. The timestamp can include a previous test. The test is a real info event subject to retention and quota.

## Route to several streams

**Use as many streams as your application needs.** `app`, `security` and `schedule` are examples. You can rename them, omit them or add destinations such as `billing`, `imports` and `audit`. Each event goes to the stream identified by its key. A tag does not change the destination. All streams in an application share its ingestion quota.

Open **Integrations** from the default stream, then check additional streams in the same application. Copy the generated configuration, helper and tests for your language. Logivelle generates aliases from stream names. Keep aliases stable in your application, even if a stream is renamed. Each stream enforces its own authentication policy. Each test has its own receipt. A copyable prompt for your AI coding agent includes the aliases and variable names without secret values.

For example, use the following server secrets for three standard streams named app, security and billing. These names are examples. Keep secrets out of source control and prompts. Only use aliases selected by trusted server code. Do not accept a stream name from a request.

~~~dotenv
LOGIVELLE_URL=https://logs.example.org
LOGIVELLE_KEY_APP=REPLACE_ME
LOGIVELLE_KEY_SECURITY=REPLACE_ME
LOGIVELLE_KEY_BILLING=REPLACE_ME
~~~

| Client | Route an event to security |
| --- | --- |
| Bash + cURL | Save [route.sh](route.sh) and run **bash route.sh security** for a test |
| PHP | App\Support\Logivelle::route('security', 'Access denied', 'warning') |
| Node.js | await send('Access denied', 'warning', 'security') |
| Python | send('Access denied', 'warning', stream='security') |

An explicit destination without a key fails locally. No other stream receives the message. Single-stream clients can still use LOGIVELLE_KEY. For Laravel, replace the previous listener and config together to avoid duplicate sends. Laravel's config maps arbitrary environment variable names to aliases.

### Add another destination

1. Create **billing** in **Streams and settings**. Select it alongside **app** and **security** in **Integrations**. Save its own key as `LOGIVELLE_KEY_BILLING` on the sender.
2. Refresh the generated configuration. For the helpers above, replace the destination argument `security` with `billing` for payment events. Keep login events on `security`. For the PHP SDK, add `'billing' => getenv('LOGIVELLE_KEY_BILLING')` to the streams map and call `$logs->send('Invoice paid', stream: 'billing')`.
3. With **logivelle/laravel**, publish the config once with `php artisan vendor:publish --tag=logivelle-config`. Add `billing` to the list used to build `$streams` in `config/logivelle.php`. Add `'payments' => 'billing'` to the existing `channels` map. Rebuild cached config and restart persistent workers. Run `php artisan logivelle:test billing`, then try `Log::channel('payments')->info('Invoice paid')`. A custom environment variable alone does not register a new channel.
4. Verify the test in **billing** and check for duplicate forwarding in the other streams. Repeat for each new destination, following its own signing policy. Never reuse a key to target a different stream.

## Composer packages

Laravel 0.1.4 defaults to deferred Monolog delivery. For [optional encrypted queues, batches, SQL diagnostics, failure events and request IDs](https://github.com/pokertour/Logivelle-Laravel#optional-delivery-and-diagnostics-014), configure the sending application. Run `php artisan logivelle:deploy "$GIT_SHA" app` after a successful release to enable comparisons in Intelligence.

Install one package in the sending application. Composer resolves dependencies directly from Packagist.

| Application | Command | Package |
| --- | --- | --- |
| Laravel 13 | `composer require logivelle/laravel` | [Laravel SDK](https://packagist.org/packages/logivelle/laravel) |
| Standalone PHP 8.2+ | `composer require logivelle/php` | [PHP SDK](https://packagist.org/packages/logivelle/php) |

The Laravel SDK includes the PHP client. For standalone PHP, [create a client with explicit stream keys](https://github.com/pokertour/Logivelle-PHP#install-from-packagist). The Artisan commands and Log facade examples below apply to Laravel only.

Set LOGIVELLE_URL and LOGIVELLE_KEY_APP. Add LOGIVELLE_KEY_SECURITY or LOGIVELLE_KEY_SCHEDULE for dedicated channels. Configure the [matching signature mode and private keys](https://github.com/pokertour/Logivelle-PHP#signing-and-mtls) for protected destinations. Remove previous forwarding listeners and clear cached configuration. Run `php artisan logivelle:test` or `php artisan logivelle:test security`. Check the destination in Logivelle.

```php
Log::info('Application started');
Log::channel('security')->warning('Login failed');
Log::channel('schedule')->info('Backup completed');
```

See [Laravel configuration and retries](https://github.com/pokertour/Logivelle-Laravel) and [PHP examples](https://github.com/pokertour/Logivelle-PHP). The following Laravel sections are alternatives for applications without the package.

## Laravel

For standard streams only. To upgrade an existing listener, follow [Laravel with hybrid signatures](#laravel-with-hybrid-signatures) instead.

1. Copy [Logivelle.php](Logivelle.php) to app/Support/Logivelle.php. Enable PHP cURL.
2. Set the URL and stream keys in the sender's .env. Paste [laravel.config](laravel.config) inside the array returned by config/services.php.
3. Paste [laravel.boot](laravel.boot) inside AppServiceProvider::boot(). Refresh cached configuration and restart long-lived workers.
4. In Artisan Tinker, run `Log::info('Logivelle connection test');`. Without Tinker, run the same call from application code.

~~~php
Log::warning('Job failed'); // default stream
Log::info('Login successful', ['logivelle_stream' => 'security']);
Log::warning('Login refused', ['logivelle_stream' => 'security']);
~~~

Explicitly routed events are forwarded at any level. Untagged events use the default stream for warning and higher, plus the test message. The listener does not infer a security event from its text. For existing applications, mark authentication and permission events at their logging sites. Local logging stays enabled. No request headers, context arrays or stack traces are automatically included.

## Other servers

Copy the linked file next to your code. Set the environment variables for the application process. These examples send one event per call.

**PHP 8+** with cURL · [Logivelle.php](Logivelle.php)

```php
require_once __DIR__.'/Logivelle.php';
$sent = \App\Support\Logivelle::send('Payment declined', 'warning');
```

**Node.js 20+** · [logivelle.mjs](logivelle.mjs)

```js
import { send } from './logivelle.mjs'
const sent = await send('Payment declined', 'warning')
```

**Python 3** · [logivelle.py](logivelle.py)

```python
from logivelle import send
sent = send("Payment declined", "warning")
```

These helpers return a boolean and use short network timeouts. They do not queue or retry events. PHP and Python read APP_ENV, Node reads NODE_ENV, with production as the default. Keep messages at or below 4,000 characters and remove sensitive values before sending. For high volume use the [batch API](../README.md#api-reference). For existing raw log files see [parsing and storage](../docs/pipeline.md).

## Signed, hybrid and strict streams

The standalone examples above target standard direct streams. For any signed destination, open **Integrations** and select all destinations together. Copy the generated configuration, send.sh and the selected server adapter. The files under signed/ are templates. Logivelle fills in the allowed aliases, signing directories and exact mode of each stream. Regenerate after policy or selection changes. Managed-only destinations require [Logivelle Agent](https://github.com/pokertour/Logivelle-Agent#hybrid-enrollment) and are excluded from direct examples.

Use a Linux sender with Bash, cURL and OpenSSL 3.5+. Save send.sh beside the adapter (app/Support in Laravel). Enable proc_open for PHP. The adapter sends the token, HTTPS origin and serialized JSON over stdin. The script runs synchronously, creates private temporary files, signs the exact body, refuses redirects and checks HTTP 201. For high-volume or latency-sensitive workloads use a queue or managed agent.

Under /etc/logivelle/senders/<stream-id>/ protect private files with mode 0600. Reuse existing keys or use the UI generation step and register only the public keys in Streams and settings. Signed and strict use ed.pem. Hybrid modes use both ed.pem and ml.pem. Strict modes additionally need client.crt and client.key. See [ingestion security](../docs/ingestion-security.md) for certificate pins and proxy limits. Verify each test in the event drawer. Never post credentials or private keys in an AI prompt.

### Laravel with hybrid signatures

For example, keep `app` standard and sign `security` with Ed25519 and ML-DSA-65. Both streams still need their own Bearer tokens. The generated script selects the policy by alias. Signatures authenticate the request body. HTTPS protects it in transit.

1. In the **sending application's runtime** (inside its container if applicable), check Bash, cURL, PHP `proc_open` and `openssl list -signature-algorithms | grep -i ML-DSA-65`. Check the Logivelle server too. Keep clocks synchronized.
2. In **Streams and settings**, configure the hybrid stream and register the sender's public keys. Use **Integrations → Prepare signing keys** for new keys. Keep private keys outside the repository and readable only by the sending account. For containers, persist them across deployments. Coordinate the switch with the sender deployment because unsigned requests will fail once enforcement starts.
3. Open **Integrations** with `app` as the default. Select both streams and **Laravel**. Use the generated environment variable names and supply the real tokens privately. Replace the Logivelle entry in `config/services.php` and the existing listener in `AppServiceProvider::boot()`. Keep a single listener. The generated listener passes `$stream` to `Logivelle::send()`, which the standard listener omits.
4. Save the generated `app/Support/Logivelle.php` and `app/Support/send.sh` together. Do not copy the unresolved templates from GitHub. Refresh configuration with `php artisan config:cache` if using cached configuration. Restart long-running processes, including queue workers and Octane where applicable.
5. Run the generated test for each destination. For these aliases, use Artisan Tinker:

~~~php
Log::info('Logivelle connection test', ['logivelle_stream' => 'app']);
Log::info('Logivelle connection test', ['logivelle_stream' => 'security']);
~~~

Confirm both receipts in the intended streams. Local log output alone does not confirm delivery. If only the hybrid test fails, check the selected alias, key directory, clock and [proxy header limits](../docs/ingestion-security.md#hybrid-signatures). Regenerate the examples after changing a stream policy.

## OpenTelemetry logs

Send OTLP/HTTP JSON to `POST /api/otlp/v1/logs`. Select **Integrations → OpenTelemetry** for each stream. A Collector configuration fragment for a standard stream follows. Define the receiver separately. For multiple streams use distinct exporters and route each service to exactly one pipeline.

```yaml
processors:
  batch/logivelle:
    send_batch_size: 50
    send_batch_max_size: 50
exporters:
  otlphttp/logivelle:
    logs_endpoint: https://logs.example.org/api/otlp/v1/logs
    encoding: json
    compression: none
    headers:
      Authorization: Bearer ${env:LOGIVELLE_KEY}
service:
  pipelines:
    logs:
      receivers: [otlp]
      processors: [batch/logivelle]
      exporters: [otlphttp/logivelle]
```

Use TLS and a server-side secret. The endpoint applies normal stream authorization, signatures, source restrictions, quota, native mappings and privacy. Signed streams require a signing gateway for the exact path and body. Never relax the stream policy to connect a collector.

This subset accepts 1–50 records per request and 512 KiB before and after mapping. Reduce batch size for large events. It supports string, numeric, boolean, array and key/value bodies, resource attributes, severity numbers, trace ID as request ID, span ID, source time and HTTP response status. Non-string bodies are retained in context. Arrival time drives the explorer. Successful ingestion returns HTTP 200 and `{}`. Unsupported records reject the batch. No protobuf, gRPC, compressed bodies, byte values, metrics or spans. Use a collector to convert formats first.

## Stream routing

Split one authenticated input by severity, tags or message using [server-side routing](../docs/routing.md). Keep a single sender key when the server should classify events. Use separate sender credentials for distinct trust boundaries.

When [input exclusions](../docs/routing.md#exclude-noise-before-storage) are active, a successful batch may report fewer accepted events. Count accepted plus excluded before retrying. Excluded events are intentional.
