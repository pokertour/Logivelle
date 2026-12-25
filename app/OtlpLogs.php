<?php

namespace App;

final class OtlpLogs
{
    private static function items(mixed $items): array
    {
        abort_unless(is_array($items) && array_is_list($items), 422);
        foreach ($items as $item) {
            abort_unless(is_array($item), 422);
        }

        return $items;
    }

    private static function attributes(mixed $items): array
    {
        $result = [];
        foreach (self::items($items) as $item) {
            $key = $item['key'] ?? null;
            abort_unless(is_string($key) && $key !== '' && strlen($key) <= 150, 422);
            $result[$key] = self::value($item['value'] ?? null);
        }

        return $result;
    }

    private static function value(mixed $value): mixed
    {
        abort_unless(is_array($value) && count($value) === 1, 422);
        $v = current($value);

        return match (array_key_first($value)) {
            'stringValue','intValue','doubleValue','boolValue' => is_scalar($v) ? $v : abort(422),
            'arrayValue' => array_map(self::value(...), self::items($v['values'] ?? [])),
            'kvlistValue' => self::attributes($v['values'] ?? []),
            default => abort(422)
        };
    }

    public static function events(array $data): array
    {
        $events = [];
        $bytes = 0;
        foreach (self::items($data['resourceLogs'] ?? null) as $resource) {
            $attrs = self::attributes($resource['resource']['attributes'] ?? []);
            foreach (self::items($resource['scopeLogs'] ?? null) as $scope) {
                foreach (self::items($scope['logRecords'] ?? null) as $record) {
                    abort_if(count($events) >= 50, 413);
                    $n = $record['severityNumber'] ?? 0;
                    abort_unless(is_int($n) && $n >= 0 && $n <= 24, 422);
                    $level = match (true) {
                        $n >= 21 => 'critical',$n >= 17 => 'error',$n >= 13 => 'warning',$n >= 9 || ! $n => 'info',default => 'debug'
                    };
                    $body = self::value($record['body'] ?? null);
                    $attributes = self::attributes($record['attributes'] ?? []);
                    $context = ['resource' => $attrs, 'attributes' => $attributes];
                    foreach (['timeUnixNano', 'spanId', 'severityText'] as $name) {
                        if (isset($record[$name])) {
                            abort_unless(is_scalar($record[$name]), 422);
                            $context[$name] = $record[$name];
                        }
                    }
                    $event = ['level' => $level, 'message' => is_string($body) ? $body : 'OTLP log', 'context' => $context];
                    if (! is_string($body)) {
                        $event['context']['body'] = $body;
                    }
                    if (isset($record['traceId'])) {
                        abort_unless(is_string($record['traceId']) && preg_match('/^[a-f0-9]{32}$/iD', $record['traceId']), 422);
                        $event['request_id'] = strtolower($record['traceId']);
                    }
                    if (isset($attrs['service.name'])) {
                        $event['tags']['service'] = $attrs['service.name'];
                    }
                    if (isset($attrs['service.version'])) {
                        $event['release'] = $attrs['service.version'];
                    }
                    $event['environment'] = $attrs['deployment.environment.name'] ?? $attrs['deployment.environment'] ?? 'production';
                    if (isset($attributes['http.response.status_code'])) {
                        $event['http_status'] = $attributes['http.response.status_code'];
                    }
                    $bytes += strlen(json_encode($event, JSON_THROW_ON_ERROR));
                    abort_if($bytes > 524288, 413);
                    $events[] = $event;
                }
            }
        }

        return $events;
    }
}
