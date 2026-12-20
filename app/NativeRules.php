<?php

namespace App;

final class NativeRules
{
    public const LEVELS = ['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'];

    public const PATH = 'regex:/\A(?:context|tags)(?:\.[a-zA-Z0-9_-]+){1,8}\z/';

    public const EMPTY_RULES = ['ip' => '', 'user' => '', 'category' => '', 'masks' => [], 'conditions' => []];

    // Work on sanitized data only. Keep the original severity without duplicating the payload.
    public static function apply(array &$event, array $rules): array
    {
        $columns = [];
        foreach ($rules['masks'] as $path) {
            if (data_get($event, $path) !== null) {
                data_set($event, $path, '[masqué]');
            }
        }
        foreach (['ip', 'user', 'category'] as $field) {
            $value = self::value($event, $rules[$field] ?? null);
            if ($value !== null && mb_strlen($value) <= 255 && ($field !== 'ip' || filter_var($value, FILTER_VALIDATE_IP))) {
                $columns['field_'.$field] = $value;
            }
        }
        foreach ($rules['conditions'] as $rule) {
            if (self::value($event, $rule['path']) === $rule['equals']) {
                $columns['original_level'] = $event['level'];
                $event['level'] = $rule['level'];
                break;
            }
        }

        return $columns;
    }

    private static function value(array $event, ?string $path): ?string
    {
        $value = $path ? data_get($event, $path) : null;

        return is_scalar($value) && $value !== '[masqué]' && (string) $value !== '' ? (string) $value : null;
    }
}
