<?php

namespace App;

final class LogPolicy
{
    const DEFAULTS = ['health' => false, 'icon' => false, 'debug' => false, 'percent' => 100, 'pattern' => ''];

    const HEALTH = '~(?:^|\s|https?://[^/ ]+)/(?:healthz?|readyz?|livez?|api/v1/health)(?:[?\s"]|$)~i';

    const ICON = '~(?:^|\s|https?://[^/ ]+)/favicon\.ico(?:[?\s"]|$)~i';

    public static function error(array $e): bool
    {
        return in_array($e['level'], ['error', 'critical', 'alert', 'emergency'], true)
            || (int) self::status($e) >= 500 || ! empty($e['exception']);
    }

    public static function status(array $e)
    {
        $status = $e['http_status'] ?? $e['context']['http_status'] ?? $e['tags']['http_status'] ?? $e['context']['status'] ?? $e['tags']['status'] ?? null;

        return is_scalar($status) ? $status : null;
    }

    public static function keep(array $e, array $policy): int
    {
        if (self::error($e)) {
            return 100;
        }
        $text = $e['message'];
        foreach (['path', 'url', 'route', 'request'] as $key) {
            $field = $e['context'][$key] ?? $e['tags'][$key] ?? null;
            if (is_string($field)) {
                $text .= ' '.$field;
            }
        }
        if (($policy['debug'] && $e['level'] === 'debug') ||
           ($policy['health'] && preg_match(self::HEALTH, $text)) ||
           ($policy['icon'] && preg_match(self::ICON, $text)) ||
           ($policy['pattern'] !== '' && @preg_match(LogParser::expression($policy['pattern']), $e['message']) === 1)) {
            return 0;
        }

        return (string) self::status($e) === '200' ? (int) $policy['percent'] : 100;
    }

    public static function suggestions(): array
    {
        return [
            'Errors' => [['level', 'min', 'error']],
            'Scheduler' => [['channel', 'regex', '(?i)^(schedule[r]?|cron)$'], ['message', 'regex', '(?i)\\b(schedule[dr]?|cron)\\b']],
            'HTTP' => [['http_status', 'regex', '^[1-5][0-9]{2}$'], ['context.status', 'regex', '^[1-5][0-9]{2}$'], ['message', 'regex', '^(GET|HEAD|POST|PUT|PATCH|DELETE) /']],
            'Application' => [['level', 'is', 'info']],
        ];
    }

    public static function rule(string $name, int $target): array
    {
        $conditions = array_map(fn ($c) => array_combine(['field', 'op', 'value'], $c), self::suggestions()[$name]);

        return ['target' => $target, 'copy' => false, 'mode' => 'any', 'conditions' => $conditions];
    }
}
