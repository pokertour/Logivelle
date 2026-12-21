<?php

namespace App;

use Illuminate\Support\Facades\DB;

final class CollectorAutomation
{
    public static function inventory(object $agent): array
    {
        $present = array_fill_keys(json_decode($agent->inventory ?? '[]', true), true);
        $items = [];
        foreach (json_decode($agent->catalog ?? '[]', true) as $entry) {
            $alias = $entry['source'];
            $prefix = match ($entry['kind']) {
                'docker' => '/^(docker|compose):/', 'file' => '/^file:/','journald' => '/^unit:/',default => null
            };
            if ($prefix && isset($present[$alias]) && preg_match($prefix, $alias)) {
                $items[$alias] = $entry;
            }
        }

        return $items;
    }

    public static function matches(object $agent, ?object $draft = null): array
    {
        $rules = DB::table('collector_rules')->where('agent_id', $agent->id)->get();
        if ($draft) {
            $rules->push($draft);
        }
        if ($rules->isEmpty()) {
            return [];
        }
        $blocked = array_fill_keys([...json_decode($agent->ignored ?? '[]', true), ...DB::table('agent_routes')->where('agent_id', $agent->id)->pluck('source')->all()], true);
        $matches = [];
        foreach (self::inventory($agent) as $alias => $entry) {
            if (isset($blocked[$alias])) {
                continue;
            }
            $winner = null;
            foreach ($rules as $rule) {
                if ($rule->kind !== $entry['kind'] || ! fnmatch($rule->pattern, $entry['name'], FNM_NOESCAPE | FNM_PATHNAME)) {
                    continue;
                }
                if ($winner) {
                    continue 2;
                }
                $winner = $rule;
            }
            if ($winner && (! $draft || $winner === $draft)) {
                $matches[$alias] = ['name' => $entry['name'], 'stream' => $winner->stream_id];
            }
        }

        return $matches;
    }

    public static function target(object $agent, int $id): bool
    {
        return DB::table('streams as s')->join('projects as p', 'p.id', 's.project_id')
            ->where('s.id', $id)->where('s.api_only', false)->where('s.deleting', false)->where('p.deleting', false)
            ->when($agent->dedicated_to, fn ($q) => $q->where('s.project_id', $agent->dedicated_to))
            ->lockForUpdate()->first(['s.id']) !== null;
    }

    public static function containers(object $agent): array
    {
        $names = [];
        foreach (self::inventory($agent) as $alias => $entry) {
            if ($entry['kind'] === 'docker') {
                $names[$alias] = $entry['name'];
            }
        }

        return $names;
    }

    private static function notify(object $agent): void
    {
        $report = json_decode($agent->reported_config ?? '{}', true);
        if ($agent->docker_watch === null || ($report['discovery']['docker'] ?? 'ready') !== 'ready'
            || ! in_array('docker', $report['values']['inventories'] ?? [], true)
            || in_array('docker', $report['values']['disabled'] ?? [], true)) {
            return;
        }
        $names = self::containers($agent);
        $previous = json_decode($agent->docker_watch, true);
        $new = array_diff_key($names, $previous);
        if ($names != $previous) {
            DB::table('agents')->where('id', $agent->id)->update(['docker_watch' => json_encode($names)]);
        }
        if (! $new) {
            return;
        }
        $summary = count($new).' · '.mb_strimwidth(implode(', ', array_slice($new, 0, 5)), 0, 220, '…');
        $users = DB::table('users')->where('admin', true)->where('suspended', false)->pluck('id');
        foreach ($users as $user) {
            DB::table('discovery_alerts')->insert(['agent_id' => $agent->id, 'user_id' => $user, 'summary' => $summary, 'created_at' => now()]);
        }
    }

    public static function run(): void
    {
        DB::table('agents')->select('id')->where('seen', '>=', now()->subMinutes(2))
            ->where(fn ($q) => $q->whereNotNull('docker_watch')->orWhereIn('id', DB::table('collector_rules')->select('agent_id')))
            ->chunkById(50, function ($agents) {
                foreach ($agents as $item) {
                    try {
                        DB::transaction(function () use ($item) {
                            $agent = DB::table('agents')->lockForUpdate()->find($item->id);
                            if (! $agent || ! $agent->seen || $agent->seen < now()->subMinutes(2)->toDateTimeString()) {
                                return;
                            }
                            self::notify($agent);
                            $allowed = [];
                            $created = 0;
                            foreach (self::matches($agent) as $source => $match) {
                                $stream = $match['stream'];
                                $allowed[$stream] ??= self::target($agent, $stream);
                                if (! $allowed[$stream]) {
                                    continue;
                                }
                                $id = DB::table('agent_routes')->insertGetId(['agent_id' => $agent->id, 'source' => $source, 'stream_id' => $stream, 'automated' => true]);
                                Security::record('agent.auto-route', 'agent:'.$agent->id.'/route:'.$id.'/stream:'.$stream);
                                if (++$created >= 100) {
                                    break;
                                }
                            }
                        }, 3);
                    } catch (\Throwable $e) {
                        report($e);
                    }
                }
            });
    }
}
