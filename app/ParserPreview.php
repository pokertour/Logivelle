<?php

namespace App;

use Illuminate\Validation\ValidationException;

final class ParserPreview
{
    public static function inspect(string $sample, array $config): array
    {
        if (strlen($sample) > 65536) {
            throw ValidationException::withMessages(['sample' => __('Invalid or oversized log.')]);
        }
        $lines = ($config['multiline'] ?? false) ? [$sample] : preg_split('/\r?\n/', rtrim($sample, "\r\n"), 101);
        if (count($lines) > 100) {
            throw ValidationException::withMessages(['sample' => __('Maximum 100 examples.')]);
        }
        $rows = [];
        $start = hrtime(true);
        foreach ($lines as $line) {
            $captures = [];
            $event = $error = null;
            try {
                $event = LogParser::parse($line, $config, $captures);
                $state = ! $event ? 'Excluded' : ($event['context']['_parser'] === 'unmatched' ? 'Kept raw' : 'Matched');
            } catch (ValidationException $e) {
                $state = 'Failed';
                $error = $e->getMessage();
            }
            $parts = [];
            $cursor = 0;
            sort($captures);
            foreach ($captures as [$offset, $length, $key]) {
                if ($offset < $cursor) {
                    continue;
                }
                $parts[] = [null, substr($line, $cursor, $offset - $cursor)];
                $parts[] = [$key, substr($line, $offset, $length)];
                $cursor = $offset + $length;
            }
            $parts[] = [null, substr($line, $cursor)];
            $rows[] = compact('parts', 'event', 'state', 'error');
        }

        return ['rows' => $rows, 'counts' => array_count_values(array_column($rows, 'state')),
            'ms' => round((hrtime(true) - $start) / 1e6 / count($rows), 3),
            'suggestion' => LogParser::detect($lines[0])];
    }
}
