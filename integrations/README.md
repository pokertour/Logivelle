# Send logs from a server

Use **Your first log** on an empty application or **Streams and settings** to create a stream and save its key in the sending application's secret store. Open **Integrations** next to the stream for copyable commands and a receipt check. Each stream has its own key. Do not put keys in frontend JavaScript, mobile binaries or Git.

![Stream setup and test receipt](../docs/images/integrations.png)

Set LOGIVELLE_URL to the Logivelle origin reachable from the sender (for example https://logs.example.org), without /api/v1. Set LOGIVELLE_KEY to the stream key. For a terminal test in Bash:

```bash
export LOGIVELLE_URL=https://logs.example.org
read -rsp 'Stream key: ' LOGIVELLE_KEY
export LOGIVELLE_KEY
bash integrations/curl.sh
unset LOGIVELLE_KEY
```

Look for HTTP 201 and accepted=1. The visible receipt panel checks every five seconds until a new test arrives. Use **View log** to inspect it or **Check again** to verify the latest UTC receipt of “Logivelle connection test” in that stream. The timestamp can include a previous test. The test is a real info event subject to retention and quota.

## Laravel

1. Copy [Logivelle.php](Logivelle.php) to app/Support/Logivelle.php. Enable PHP cURL.
2. Set the two variables in the sender's .env. Paste [laravel.config](laravel.config) inside the array returned by config/services.php.
3. Paste [laravel.boot](laravel.boot) inside AppServiceProvider::boot(). Refresh cached configuration and restart long-lived workers.
4. In Artisan Tinker, run `Log::info('Logivelle connection test');`. Without Tinker, run the same call from application code.

The listener forwards Laravel log events at warning level or above, plus the test message. Keep the existing local logger enabled. No request headers, context arrays or stack traces are automatically included.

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
