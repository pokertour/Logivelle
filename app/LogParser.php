<?php

namespace App;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LogParser
{
    const LEVELS = ['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'];

    const PRESETS = [
        'text' => '(?<message>.+)',
        'laravel' => '^\[(?<timestamp>[^\]]+)\]\s+(?<environment>[\w-]+)\.(?<level>\w+):\s*(?<message>.+)$',
        'monolog' => '^\[(?<timestamp>[^\]]+)\]\s+(?<channel>[\w-]+)\.(?<level>\w+):\s*(?<message>.+)$',
        'php' => '^\[(?<timestamp>[^\]]+)\]\s+(?:PHP )?(?<level>Fatal error|Warning|Notice|Error|Parse error):\s*(?<message>.+)$',
        'nginx' => '^(?<ip>\S+) \S+ \S+ \[(?<timestamp>[^\]]+)\] "(?<message>[^"]+)" (?<status>\d{3}) (?<bytes>\S+)',
        'apache' => '^(?<ip>\S+) \S+ \S+ \[(?<timestamp>[^\]]+)\] "(?<message>[^"]+)" (?<status>\d{3}) (?<bytes>\S+)',
        'syslog' => '^(?:<\d+>)?(?<timestamp>\w{3}\s+\d+ \d\d:\d\d:\d\d|\S+)\s+(?<host>\S+)\s+(?<service>[^:]+):\s*(?<message>.+)$',
        'python' => '^(?<level>DEBUG|INFO|WARNING|ERROR|CRITICAL):(?<logger>[^:]+):(?<message>.+)$',
        'node' => '^\[?(?<level>debug|info|warn|error|fatal)\]?[ :]+(?<message>.+)$',
        'json' => '', 'docker' => '', 'regex' => '',
    ];

    public static function formats(): array
    {
        return array_diff(['auto', ...array_keys(self::PRESETS)], ['regex']);
    }

    public static function check(array $config): void
    {
        foreach (['pattern', 'exclude', 'mask'] as $field) {
            if (($config[$field] ?? '') !== '') {
                self::match($config[$field], '');
            }
        }
        if ($config['kind'] === 'regex' && ! str_contains($config['pattern'] ?? '', '<message>')) {
            self::invalid('Add a named message capture.');
        }
    }

    private static function invalid(string $message): never
    {
        throw ValidationException::withMessages(['parser' => __($message)]);
    }

    public static function expression(string $pattern): string
    {
        if (strlen($pattern) > 1024 || str_contains($pattern, "\x1f") || str_contains($pattern, '(*') || preg_match('/\{\d{4,}/', $pattern)) {
            self::invalid('Invalid or expensive expression.');
        }

        return "\x1f(*LIMIT_MATCH=50000)(*LIMIT_DEPTH=256)".$pattern."\x1fsu";
    }

    private static function match(string $pattern, string $line): array
    {
        $ok = @preg_match(self::expression($pattern), $line, $matches, PREG_UNMATCHED_AS_NULL);
        if ($ok === false) {
            self::invalid('Invalid or expensive expression.');
        }

        return array_filter($matches, fn ($v, $k) => is_string($k) && $v !== null, ARRAY_FILTER_USE_BOTH);
    }

    public static function detect(string $line): array
    {
        if (str_starts_with(ltrim($line), '{')) {
            $data = json_decode($line, true, 32);
            if (is_string($data['log'] ?? null) && isset($data['stream'])) {
                return ['docker', 98, null];
            }
            if (is_string($data['message'] ?? null)) {
                return ['json', 98, null];
            }

            return ['text', 0, null];
        }

        // Dispatch by signature. Two pairs of presets accept identical input.
        $candidates = match (true) {
            str_starts_with($line, '[') => ['laravel', 'php', 'node'],
            str_contains($line, ' [') && str_contains($line, '] "') => ['nginx'],
            preg_match('/^(DEBUG|INFO|WARNING|ERROR|CRITICAL):/', $line) === 1 => ['python', 'node'],
            preg_match('/^(?:<\d+>|[A-Z][a-z]{2} \d|\d{4}-\d\d-\d\dT)/', $line) === 1 => ['syslog'],
            default => ['node'],
        };
        foreach ($candidates as $kind) {
            if (@preg_match(self::expression(self::PRESETS[$kind]), $line)) {
                return match ($kind) {
                    'laravel' => ['laravel', 65, 'monolog'],
                    'nginx' => ['nginx', 65, 'apache'],
                    default => [$kind, 90, null],
                };
            }
        }

        return ['text', 0, null];
    }

    public static function parse(string $line, array $config, ?array &$captures = null): ?array
    {
        if (! mb_check_encoding($line, 'UTF-8') || strlen($line) > 65536 || trim($line) === '') {
            self::invalid('Invalid or oversized log.');
        }
        if (($config['exclude'] ?? '') !== '') {
            $hit = @preg_match(self::expression($config['exclude']), $line);
            if ($hit === false) {
                self::invalid('Invalid or expensive expression.');
            }
            if ($hit) {
                return null;
            }
        }
        if (($config['mask'] ?? '') !== '') {
            $line = @preg_replace(self::expression($config['mask']), '[redacted]', $line, -1) ?? self::invalid('Invalid or expensive expression.');
            if (strlen($line) > 65536) {
                self::invalid('Invalid or oversized log.');
            }
        }
        $original = $line;
        $kind = $config['kind'];
        if ($kind === 'auto') {
            [$kind, $score, $alternative] = self::detect($line);
            $config['failure'] = 'keep';
            $config['raw'] = true;
            if ($kind === 'text' && str_starts_with(ltrim($line), '{')) {
                $unknown = json_decode($line, true, 32);
                if (is_array($unknown)) {
                    $line = json_encode(self::clean($unknown), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                }
            }
        }
        if (in_array($kind, ['json', 'docker'])) {
            $decoded = json_decode($line, true, 32);
            $fields = is_array($decoded) ? $decoded : [];
            $fields['message'] = data_get($fields, $config['message_path'] ?? ($kind === 'docker' ? 'log' : 'message'));
            $fields['level'] = data_get($fields, $config['level_path'] ?? 'level_name') ?? $fields['level'] ?? null;
            if ($kind === 'docker' && ($fields['stream'] ?? '') === 'stderr') {
                $fields['level'] = 'error';
            }
        } else {
            $pattern = $kind === 'regex' ? $config['pattern'] : self::PRESETS[$kind];
            $fields = self::match($pattern, $line);
            if ($captures !== null && empty($config['mask']) && $fields) {
                preg_match(self::expression($pattern), $line, $offsets, PREG_OFFSET_CAPTURE);
                foreach ($fields as $key => $value) {
                    if ($value !== '') {
                        $captures[] = [$offsets[$key][1], strlen($value), $key];
                    }
                }
            }
        }
        $failed = ! is_string($fields['message'] ?? null) || trim($fields['message']) === '';
        if ($failed && ($config['failure'] ?? 'reject') === 'reject') {
            self::invalid('The log does not match the parser.');
        }
        $message = $failed ? $line : $fields['message'];
        $level = is_scalar($fields['level'] ?? null) ? strtolower((string) $fields['level']) : '';
        $level = match ($level) {
            'warn','wrn' => 'warning','fatal','fatal error','crit' => 'critical','parse error','err' => 'error','emerg' => 'emergency',default => $level
        };
        if (in_array($kind, ['nginx', 'apache']) && isset($fields['status'])) {
            $level = $fields['status'] >= 500 ? 'error' : ($fields['status'] >= 400 ? 'warning' : 'info');
        }
        $event = ['message' => mb_substr($message, 0, 4000), 'level' => in_array($level, self::LEVELS) ? $level : ($config['level'] ?? 'info')];
        if (is_string($fields['environment'] ?? null) && trim($fields['environment']) !== '') {
            $event['environment'] = $fields['environment'];
        }
        if (isset($fields['timestamp']) && is_string($fields['timestamp']) && ! empty($config['date_format'])) {
            $stamp = \DateTimeImmutable::createFromFormat($config['date_format'], $fields['timestamp'], new \DateTimeZone($config['timezone'] ?? 'UTC'));
            if ($stamp) {
                $fields['source_time'] = $stamp->format(DATE_ATOM);
            }
        }
        unset($fields['_raw']);
        unset($fields['message'],$fields['level'],$fields['environment']);
        if ($kind === 'docker') {
            unset($fields['log']);
        }
        if ($fields) {
            $event['context'] = $fields;
        }
        $event['context']['_parser'] = $failed ? 'unmatched' : 'matched';
        if (isset($score)) {
            $event['context']['_detection'] = compact('kind', 'score', 'alternative');
            if (! $score) {
                $event['context']['_parser'] = 'unmatched';
            }
            if (mb_strlen($event['environment'] ?? '') > 80) {
                unset($event['environment']);
            }
        }
        if (($config['raw'] ?? false) || $failed || mb_strlen($message) > 4000) {
            $event['context']['_raw'] = self::maskedSource($original, $fields);
        }

        return self::clean($event);
    }

    private static function maskedSource(string $source, array $fields): string
    {
        $json = json_decode($source, true, 32);
        if (is_array($json)) {
            $safe = self::clean($json);
            if ($safe !== $json) {
                return json_encode($safe, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }
        }
        // A named capture may be sensitive even without a key=value prefix.
        $safe = self::clean($fields, 1);
        foreach ($fields as $key => $value) {
            if (is_string($value) && $value !== '' && $safe[$key] !== $value) {
                $source = str_replace($value, '[redacted]', $source);
            }
        }

        return self::clean($source);
    }

    public static function configuration($stream): array
    {
        $definition = ! $stream->parser_id ? null : DB::table('parsers')->where('project_id', $stream->project_id)->where('id', $stream->parser_id)->value('definition');
        $preset = $stream->preset ?? null;
        $config = $definition ? json_decode($definition, true) : [
            'kind' => $preset ?: 'text', 'raw' => true, 'failure' => 'keep', 'date_format' => 'Y-m-d H:i:s',
        ];
        return $config;
    }

    public static function receive($request,$stream): array
    {
        $config = self::configuration($stream);
        $body = $request->getContent();
        $type = strtolower(trim(explode(';', $request->header('Content-Type', ''))[0]));
        if ($request->is('*/batch')) {
            abort_unless($request->isJson(), 415);
            $lines = $request->json('logs');
        } elseif ($request->is('*/ndjson')) {
            abort_unless(in_array($type, ['application/x-ndjson', 'application/ndjson']), 415);
            $lines = preg_split('/\r?\n/', rtrim($body, "\r\n"), 51);
            if (! $stream->parser_id && ! $stream->preset) {
                $config = ['kind' => 'json'];
            }
        } else {
            abort_unless($type === 'text/plain', 415);
            $lines = ($config['multiline'] ?? false) ? [rtrim($body, "\r\n")] : preg_split('/\r?\n/', rtrim($body, "\r\n"), 51);
        }
        if (! is_array($lines) || ! array_is_list($lines) || ! count($lines) || count($lines) > 50) {
            self::invalid('Send one to fifty logs.');
        }
        $events = [];
        $cache = [];
        foreach ($lines as $line) {
            if (! is_string($line)) {
                self::invalid('Invalid or oversized log.');
            }
            $e = $config['kind'] === 'auto'
                ? ($cache[$line] ??= self::parse($line, $config))
                : self::parse($line, $config);
            if ($e) {
                $events[] = $e;
            }
        }

        return [$events, count($lines) - count($events)];
    }

    public static function clean($value, $depth = 0, ?array $fields = null)
    {
        $fields ??= array_filter(array_map('trim', explode(',', Security::policy()->mask_fields)));
        if ($depth > 12) {
            return '[…]';
        }
        if (is_array($value)) {
            foreach ($value as $key => $v) {
                $value[$key] = ((in_array(strtolower((string) $key), $fields, true) && ! ($depth === 0 && in_array($key, ['level', 'environment'], true))) || preg_match('/password|passwd|secret|authorization|cookie|token|api[-_]?key|credential|private[-_]?key|session[-_]?id/i', $key)) ? '[masqué]' : self::clean($v, $depth + 1, $fields);
            }
        } elseif (is_string($value)) {
            $value = preg_replace('/\blv_(?:agent_|hybrid_|enroll_|read_)?[a-f0-9]{64}\b/i', '[masqué]', $value);
            $value = preg_replace('/((?:Bearer|Basic)\s+|(?:password|passwd|token|secret|api[-_]?key|session[-_]?id)\s*=\s*)[^\s&]+/i', '$1[masqué]', $value);
        }

        return $value;
    }
}
