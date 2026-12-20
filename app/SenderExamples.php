<?php

namespace App;

use Illuminate\Support\Str;

final class SenderExamples
{
    public const CLIENTS = ['curl' => 'cURL', 'laravel' => 'Laravel', 'php' => 'PHP', 'node' => 'Node.js', 'python' => 'Python'];

    public static function build($streams, int $primary): array
    {
        $url = rtrim(config('app.url'), '/');
        $env = ["LOGIVELLE_URL=$url"];
        $bash = ['export LOGIVELLE_URL='.escapeshellarg($url)];
        $aliases = $keys = $tests = $prompts = [];
        $multi = $streams->count() > 1;

        foreach ($streams as $stream) {
            $alias = Str::slug($stream->name, '_');
            if (! preg_match('/^[a-z][a-z0-9_]{0,40}$/D', $alias)) {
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
            $message = 'Logivelle connection test';
            $tests['curl'][] = $multi ? "bash route.sh $alias" : trim(file_get_contents(base_path('integrations/curl.sh')));
            $tests['laravel'][] = "php artisan tinker --execute=\"Log::info('$message', ['logivelle_stream' => '$alias']);\"";
            $call = $multi ? "route(\"$alias\", \"$message\")" : "send(\"$message\")";
            $tests['php'][] = "php -r 'require \"Logivelle.php\"; var_dump(\\App\\Support\\Logivelle::$call);'";
            $args = $multi ? ", \"info\", \"$alias\"" : '';
            $tests['node'][] = "node --input-type=module -e 'import {send} from \"./logivelle.mjs\"; console.log(await send(\"$message\"$args))'";
            $tests['python'][] = "python3 -c 'from logivelle import send; print(send(\"$message\"$args))'";
        }
        $default = $aliases[$primary];
        $config = "'logivelle' => [\n    'url' => env('LOGIVELLE_URL'),\n    'default' => '$default',\n    'keys' => [\n".implode("\n", $keys)."\n    ],\n],";
        $mapping = [];
        foreach ($aliases as $alias) {
            $mapping[] = $alias.' → LOGIVELLE_KEY'.($multi ? '_'.strtoupper($alias) : '');
        }
        foreach (self::CLIENTS as $id => $client) {
            $prompts[$id] = __('Integrate Logivelle in :client. Send JSON (message, level, environment) via POST to LOGIVELLE_URL/api/v1/events with Bearer authentication. Use this server-side mapping: :mapping.', ['client' => $client, 'mapping' => implode(', ', $mapping)]).' '.__(match ($id) {
                'laravel' => 'Use one Log::listen listener and config/services.php. Route by logivelle_stream in the context. Forward untagged warnings and above to :default.',
                'php' => 'Use PHP cURL with a two-second timeout and explicit routing.',
                'node' => 'Use server-side fetch, AbortSignal.timeout(2000) and redirect: error.',
                'python' => 'Use http.client with a two-second timeout and no redirects.',
                'curl' => 'Use Bash and curl with a timeout. Read keys silently and avoid shell tracing.',
            }, ['default' => $default]).' '.__('Keep local logs. Never include secrets or use a fallback for an unknown or unconfigured stream. Test each destination with Logivelle connection test and verify HTTP 201.');
        }

        return compact('aliases', 'config', 'prompts', 'multi') + ['env' => implode("\n", $env), 'bash' => implode("\n", $bash), 'tests' => array_map(fn ($lines) => implode("\n", $lines), $tests)];
    }
}
