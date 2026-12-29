<?php

namespace App;

use Illuminate\Support\Facades\DB;

final class CollectorDiagnostics
{
    public const LABELS = [
        'offline' => 'Connection lost', 'online' => 'Connection restored', 'unauthorized' => 'Agent authentication refused',
        'warning' => 'Buffer at 75% or higher', 'critical' => 'Buffer at 90% or higher', 'normal' => 'Buffer below 75%',
        'running' => 'Collection resumed', 'denied' => 'Read access denied', 'missing' => 'Source missing',
        'unavailable' => 'Collector unavailable', 'delayed' => 'Delivery delayed', 'paused' => 'Paused', 'drained' => 'Backlog delivered',
    ];

    public static function receive(int $agent, array $report): string
    {
        $data = validator($report, [
            'events' => 'present|array|list|max:40',
            'events.*' => 'array:uid,at,route,kind,code,count',
            'events.*.uid' => 'required|string|distinct|regex:/^[a-f0-9]{32}$/D',
            'events.*.at' => 'required|integer|min:0|max:4102444800',
            'events.*.route' => 'required|integer|min:0',
            'events.*.kind' => 'required|string|in:agent,file,docker,journald,syslog,unknown',
            'events.*.code' => 'required|string|in:'.implode(',', array_keys(self::LABELS)),
            'events.*.count' => 'required|integer|min:0',
            'oldest' => 'nullable|integer|min:0|max:4102444800',
            'eta' => 'nullable|integer|min:0|max:2147483647',
            'lost' => 'required|integer|min:0', 'total' => 'required|integer|min:0',
        ])->validate();
        DB::transaction(function () use ($agent, $data) {
            $host = DB::table('agents')->lockForUpdate()->find($agent) ?? abort(404);
            $events = collect($data['events'])->groupBy('route');
            foreach ($events as $id => $batch) {
                if (! $id) {
                    continue;
                }
                $query = DB::table('agent_routes')->where('agent_id', $agent)->where('id', $id);
                if ($route = $query->lockForUpdate()->first()) {
                    $history = self::merge($route->diagnostics, $batch->all(), 30);
                    $query->update(['diagnostics' => json_encode(['events' => $history], JSON_THROW_ON_ERROR)]);
                }
            }
            $data['events'] = self::merge($host->diagnostics, $data['events'], 100);
            DB::table('agents')->where('id', $agent)->update(['diagnostics' => json_encode($data, JSON_THROW_ON_ERROR)]);
        });

        return collect($data['events'])->last()['uid'] ?? 'empty';
    }

    private static function merge(?string $old, array $events, int $limit): array
    {
        return collect(array_reverse($events))->concat(json_decode($old ?? '{}', true)['events'] ?? [])
            ->uniqueStrict('uid')->take($limit)->values()->all();
    }

    public static function check(): void
    {
        $now = now()->timestamp;
        DB::table('agents')->whereNotNull('seen')->chunkById(50, function ($agents) use ($now) {
            foreach ($agents as $agent) {
                $routes = DB::table('agent_routes as r')->join('streams as s', 's.id', 'r.stream_id')
                    ->where('r.agent_id', $agent->id)->where('s.deleting', false)->get(['r.*', 's.project_id', 's.name as stream']);
                $offline = $agent->seen < now()->subMinutes(5)->toDateTimeString();
                $report = json_decode($agent->reported_config ?? '{}', true);
                $percent = 100 * ($report['used'] ?? 0) / max(1, ($report['ceiling'] ?? 1) * ($report['values']['buffer_percent'] ?? 100) / 100);
                $state = $offline ? 'offline' : ($percent >= 90 ? 'critical' : ($percent >= 75 ? 'warning' : 'ok'));
                $projects = $routes->pluck('project_id')->unique()->all();
                if ($agent->dropped != $agent->reported_drops) {
                    if ($agent->dropped > $agent->reported_drops) {
                        self::dispatch($agent, null, 'loss', 'ok', $projects, 'Agent dropped logs');
                    }
                    DB::table('agents')->where('id', $agent->id)->update(['reported_drops'=>$agent->dropped]);
                }
                $oldest = json_decode($agent->diagnostics ?? '{}', true)['oldest'] ?? null;
                if ($state === 'ok' && $agent->queued && $oldest && $now - $oldest >= 300) {
                    $state = 'delayed';
                }
                self::notify($agent, null, $state, $projects, $now);
                if ($offline) {
                    continue;
                }
                foreach ($routes as $route) {
                    $status = json_decode($route->health ?? '{}', true)['status'] ?? null;
                    if (! $route->enabled || ! $status || $status === 'paused') {
                        continue;
                    }
                    self::notify($agent, $route, $status === 'running' ? 'ok' : $status, [$route->project_id], $now);
                }
            }
        });
    }

    private static function notify(object $agent, ?object $route, string $state, array $projects, int $now): void
    {
        $target = $route ?? $agent;
        $query = DB::table($route ? 'agent_routes' : 'agents')->where('id', $target->id);
        $old = json_decode($target->diagnostic_alert ?? '{}', true);
        $sent = $old['sent'] ?? 'ok';
        if ($state === 'ok' && $sent === 'ok') {
            if ($old) {
                $query->update(['diagnostic_alert' => null]);
            }

            return;
        }
        if ($state === $sent) {
            return;
        }
        $since = $old['since'] ?? $now;
        if ($route && $state !== 'ok' && $now - $since < 300) {
            if (! $old) {
                $query->update(['diagnostic_alert' => json_encode(compact('since'))]);
            }

            return;
        }
        $label = $state === 'ok' ? 'Agent recovered' : self::LABELS[$state];
        self::dispatch($agent, $route, $state, $sent, $projects, $label);
        $query->update(['diagnostic_alert' => $state === 'ok' ? null : json_encode(['sent' => $state, 'since' => $now])]);
    }

    private static function dispatch(object $agent, ?object $route, string $state, string $sent, array $projects, string $label): void
    {
        $subs = DB::table('subscriptions as s')->join('users as u', 'u.id', 's.user_id')
            ->whereIn('s.project_id', $projects)->where('s.monitor_alerts', true)
            ->when($state === 'warning' || ($state === 'ok' && $sent === 'warning'), fn ($q) => $q->where('s.critical', false))
            ->where(function ($q) use ($route) {
                $q->where('u.admin', true);
                if ($route) {
                    $q->orWhereExists(fn ($m) => $m->selectRaw('1')->fromSub(\App\Access::members(),'members')->whereColumn('members.user_id', 'u.id')
                        ->whereColumn('members.project_id', 's.project_id')->whereIn('members.role', ['admin', 'developer']));
                }
            })->select('s.*')->get();
        foreach ($subs as $sub) {
            Alerts::send($sub, false, $label, $agent->name.($route ? ' / '.$route->stream : ''), true);
        }
    }
}
