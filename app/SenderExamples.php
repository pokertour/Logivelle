<?php

namespace App;

use Illuminate\Support\Str;

final class SenderExamples
{
    public const CLIENTS = ['curl' => 'cURL', 'laravel' => 'Laravel', 'php' => 'PHP', 'node' => 'Node.js', 'python' => 'Python'];

    public static function build($streams, int $primary): array
    {
        $streams = $streams->reject(fn ($s) => $s->agents_only);
        $protected = $streams->contains(fn ($s) => $s->ingest_mode !== 'standard');
        $routes = $setup = $policies = [];
        $url = rtrim(config('app.url'), '/');
        $env = ["LOGIVELLE_URL=$url"];
        $bash = ['export LOGIVELLE_URL='.escapeshellarg($url)];
        $aliases = $keys = $tests = $prompts = [];
        $multi = $streams->count() > 1 || ! $streams->contains('id', $primary);

        foreach ($streams as $stream) {
            $alias = Str::slug($stream->name, '_');
            if ($alias === 'esac' || ! preg_match('/^[a-z][a-z0-9_]{0,40}$/D', $alias)) {
                $alias = 'stream_'.$stream->id;
            }
            while (in_array($alias, $aliases, true)) {
                $alias .= '_'.$stream->id;
            }
            $aliases[$stream->id] = $alias;
            $var = $multi ? 'LOGIVELLE_KEY_'.strtoupper($alias) : 'LOGIVELLE_KEY';
            $keys[] = "        '$alias' => env('$var'),";
            $env[] = "$var=REPLACE_ME";
            $bash[] = "read -rsp '$alias: ' $var; echo; export $var";
            $mode = $stream->ingest_mode;
            $dir = '/etc/logivelle/senders/'.$stream->id;
            $routes[] = "  $alias) mode=$mode; dir=$dir ;;";
            $policies[] = "$alias → $var ($mode".($mode === 'standard' ? '' : ", $dir").')';
            if ($mode !== 'standard') {
                $setup[] = "# $alias · $mode";
                $setup[] = "dir=$dir";
                $setup[] = 'mkdir -p "$(dirname "$dir")" && mkdir -m 700 "$dir" || exit 1';
                $setup[] = 'openssl genpkey -algorithm ED25519 -out "$dir/ed.pem"';
                $setup[] = 'openssl pkey -in "$dir/ed.pem" -pubout -outform DER | tail -c 32 | od -An -v -tx1 | tr -d " \n"; echo';
                if (str_starts_with($mode, 'hybrid')) {
                    $setup[] = 'openssl genpkey -algorithm ML-DSA-65 -out "$dir/ml.pem"';
                    $setup[] = 'openssl pkey -in "$dir/ml.pem" -pubout -outform DER | tail -c 1952 | openssl base64 -A; echo';
                }
                if (str_ends_with($mode, 'strict')) {
                    $setup[] = '# mTLS · '.$dir.'/client.crt + '.$dir.'/client.key';
                }
            }
            $message = 'Logivelle connection test';
            $tests['curl'][] = $protected ? "printf '%s\\n%s\\n%s' \"\$$var\" \"\$LOGIVELLE_URL\" '{\"message\":\"Logivelle connection test\",\"level\":\"info\"}' | bash send.sh $alias" : ($multi ? "bash route.sh $alias" : trim(file_get_contents(base_path('integrations/curl.sh'))));
            $tests['laravel'][] = "php artisan tinker --execute=\"Log::info('$message', ['logivelle_stream' => '$alias']);\"";
            $call = $multi ? "route(\"$alias\", \"$message\")" : "send(\"$message\")";
            $tests['php'][] = "php -r 'require \"Logivelle.php\"; var_dump(\\App\\Support\\Logivelle::$call);'";
            $args = $multi ? ", \"info\", \"$alias\"" : '';
            $tests['node'][] = "node --input-type=module -e 'import {send} from \"./logivelle.mjs\"; console.log(await send(\"$message\"$args))'";
            $tests['python'][] = "python3 -c 'from logivelle import send; print(send(\"$message\"$args))'";
        }
        $default = $aliases[$primary] ?? '';
        $script = $protected ? str_replace('# __ROUTES__', implode("\n", $routes), file_get_contents(base_path('integrations/signed/send.sh'))) : '';
        $generation = $protected ? "(\nset -euo pipefail\numask 077\n".implode("\n", $setup)."\n)" : '';
        $config = "'logivelle' => [\n    'url' => env('LOGIVELLE_URL'),\n    'default' => '$default',\n    'keys' => [\n".implode("\n", $keys)."\n    ],\n],";
        $mapping = [];
        foreach ($aliases as $alias) {
            $mapping[] = $alias.' → LOGIVELLE_KEY'.($multi ? '_'.strtoupper($alias) : '');
        }
        foreach (self::CLIENTS as $id => $client) {
            if ($protected) {
                $prompts[$id] = __('Integrate Logivelle in :client with the generated send.sh for POST /api/v1/events. Use these exact routes: :routes.', ['client' => $client, 'routes' => implode('; ', $policies)]).' '.__('Pass the alias as the only argument. Pipe the token, HTTPS origin and JSON body (message, level, environment) through stdin, separated by LF. Keep secrets out of arguments and logs. Preserve local logging and fail closed.').' '.__('Sign the exact bytes with Ed25519 for signed and strict, add ML-DSA-65 for hybrid modes, and present client.crt and client.key for strict modes. Use fresh timestamps and nonces on retries. Never downgrade.').' '.__(match ($id) {
                    'laravel' => 'Use one Log::listen listener, config/services.php and logivelle_stream. Store both files in app/Support.',
                    'php' => 'Use proc_open with an argument array and a stdin pipe.',
                    'node' => 'Use child_process.spawn without a shell and handle stdin errors.',
                    'python' => 'Use subprocess.run with input bytes, a timeout and shell=False.',
                    'curl' => 'Use Bash printf and the supplied cURL script without tracing.',
                }).' '.__('Test each alias with Logivelle connection test, verify HTTP 201 and check the authentication shown in the event drawer.').' https://github.com/pokertour/Logivelle/blob/main/docs/ingestion-security.md';

                continue;
            }
            $prompts[$id] = __('Integrate Logivelle in :client. Send JSON (message, level, environment) via POST to LOGIVELLE_URL/api/v1/events with Bearer authentication. Use this server-side mapping: :mapping.', ['client' => $client, 'mapping' => implode(', ', $mapping)]).' '.__(match ($id) {
                'laravel' => $default === '' ? 'Route only explicitly tagged events using logivelle_stream.' : 'Use one Log::listen listener and config/services.php. Route by logivelle_stream in the context. Forward untagged warnings and above to :default.',
                'php' => 'Use PHP cURL with a two-second timeout and explicit routing.',
                'node' => 'Use server-side fetch, AbortSignal.timeout(2000) and redirect: error.',
                'python' => 'Use http.client with a two-second timeout and no redirects.',
                'curl' => 'Use Bash and curl with a timeout. Read keys silently and avoid shell tracing.',
            }, ['default' => $default]).' '.__('Keep local logs. Never include secrets or use a fallback for an unknown or unconfigured stream. Test each destination with Logivelle connection test and verify HTTP 201.');
        }

        if ($protected && $default !== '') {
            $prompts['laravel'] .= ' '.__('Untagged warnings go to :alias.', ['alias' => $default]);
        }
        if ($default === '') {
            foreach ($prompts as &$prompt) {
                $prompt .= ' '.__('The primary stream is agent-only. Skip untagged events.');
            }
            unset($prompt);
        }

        return compact('protected', 'script', 'generation', 'default', 'aliases', 'config', 'prompts', 'multi') + ['env' => implode("\n", $env), 'bash' => implode("\n", $bash), 'tests' => array_map(fn ($lines) => implode("\n", $lines), $tests)];
    }
}
