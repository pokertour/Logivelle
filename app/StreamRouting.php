<?php

namespace App;

use Illuminate\Support\Facades\DB;

final class StreamRouting
{
    public static function targets(object $source)
    {
        return DB::table('streams')->where('project_id', $source->project_id)
            ->where('id', '<>', $source->id)->where('deleting', false)
            ->where('ingest_mode', 'standard')->where('api_only', false)->where('agents_only', false)
            ->where(fn ($q) => $q->whereNull('source_networks')->orWhere('source_networks', ''));
    }

    public static function matches(array $event, array $condition): bool
    {
        $path = $condition['field'];
        $actual = $path === 'channel'
            ? ($event['context']['channel'] ?? $event['tags']['channel'] ?? null)
            : data_get($event, $path);
        if (! is_scalar($actual)) {
            return false;
        }
        $actual = (string) $actual;
        $value = $condition['value'];

        return match ($condition['op']) {
            'is' => $actual === $value,
            'contains' => str_contains($actual, $value),
            'regex' => @preg_match(LogParser::expression($value), mb_strcut($actual, 0, 8192, 'UTF-8')) === 1,
            'min' => $path === 'level' && in_array($value, NativeRules::LEVELS, true)
                && array_search($actual, NativeRules::LEVELS, true) >= array_search($value, NativeRules::LEVELS, true),
            default => false,
        };
    }

    public static function first(array $event, array $rules): ?int
    {
        foreach ($rules as $i => $rule) {
            $all = $rule['mode'] === 'all';
            foreach ($rule['conditions'] as $condition) {
                if (self::matches($event, $condition) !== $all) {
                    if (! $all) {
                        return $i;
                    }

                    continue 2;
                }
            }
            if ($all) {
                return $i;
            }
        }

        return null;
    }

    public static function revision($source, int $version)
    {
        return DB::table('routing_versions')->where('stream_id', $source->id)->where('version', $version);
    }

    public static function dispatch(object $source, array $prepared, bool $logs, int &$excluded = 0): array
    {
        if (empty($source->routing_version)) {
            return [[$source, $prepared]];
        }
        $version = self::revision($source, $source->routing_version)->lockForUpdate()->first();
        if (! $version) {
            return [[$source, $prepared]];
        }
        $rules = decrypt($version->definition);
        $policy = $version->filter_policy ? decrypt($version->filter_policy) : null;
        if (! $rules && ! $policy) {
            return [[$source, $prepared]];
        }
        $hits = json_decode($version->hits, true);
        $targets = self::targets($source)->whereIn('id', array_column($rules, 'target'))->get()->keyBy('id');
        $groups = $privacy = [];
        foreach ($prepared as $item) {
            [$hash,$event,$columns,$env,$bytes] = $item;
            $originalError = isset($columns['original_level']) && LogPolicy::error(['level' => $columns['original_level']]);
            $keep = $policy && ! $originalError ? LogPolicy::keep($event, $policy) : 100;
            if ($keep < 100 && (! $keep || random_int(1, 100) > $keep)) {
                $excluded++;
                $hits['ignored'] = ($hits['ignored'] ?? 0) + 1;
                $hits['bytes'] = ($hits['bytes'] ?? 0) + $bytes;

                continue;
            }
            $match = self::first($event, $rules);
            $rule = $rules[$match] ?? null;
            $target = $rule ? $targets->get($rule['target']) : null;
            // The input owns the wire bytes when both copies are retained.
            if (! $target || $rule['copy']) {
                $groups[$source->id][0] = $source;
                $groups[$source->id][1][] = $item;
            }
            if (! $target) {
                $hits['fallback']++;

                continue;
            }
            $hits[$match]++;
            $id = $target->id;
            $project = $source->project_id;
            $privacy[$id] ??= new Privacy($project, Privacy::resolve(Privacy::layers($project, $id), $project, $id));
            $native = ! $logs && $target->native_rules ? json_decode($target->native_rules, true) : [];
            if ($native) {
                $columns = NativeRules::apply($event, $native);
            }
            $privacy[$id]->apply($event, $columns, $native ?: json_decode($source->native_rules ?? '[]', true));
            $env = $event['environment'] ?? 'production';
            $groups[$id][0] = $target;
            $groups[$id][1][] = [self::fingerprint($event, $env), $event, $columns, $env, $rule['copy'] ? 0 : $bytes];
        }
        DB::table('routing_versions')->where('id', $version->id)->update(['hits' => json_encode($hits)]);
        ksort($groups);

        return $groups;
    }

    public static function fingerprint(array $e, string $env): string
    {
        $ex = $e['exception'] ?? [];

        return hash('sha256', json_encode([$env, $e['level'], $e['message'], $ex['class'] ?? null, $ex['file'] ?? null, $ex['line'] ?? null]));
    }
}
