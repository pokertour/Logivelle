<?php

namespace App;

use Illuminate\Support\Facades\DB;

class Operations
{
    public const LEVELS = ['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'];

    public static function index(array $event): array
    {
        $get = static fn ($field) => $event[$field] ?? data_get($event, 'context.'.$field) ?? data_get($event, 'tags.'.$field);
        $request = $get('request_id');
        $release = $get('release');
        $status = $get('http_status') ?? $get('status');

        return [
            'facets' => Explorer::facets($event),
            'request_id' => is_string($request) && preg_match('/^[a-zA-Z0-9._:-]{1,128}$/D', $request) ? $request : null,
            'release_name' => is_string($release) && $release !== '[masqué]' && mb_strlen($release) <= 150 ? $release : null,
            'http_status' => is_scalar($status) && preg_match('/^[1-5][0-9]{2}$/D', (string) $status) ? (int) $status : null,
        ];
    }

    public static function search($query, string $expression)
    {
        return Explorer::apply($query, $expression);
    }

    public static function events(int $project)
    {
        return DB::table('events as e')->join('issues as i', 'i.id', '=', 'e.issue_id')
            ->join('streams as s', 's.id', '=', 'i.stream_id')->where('s.project_id', $project);
    }

    public static function check(): void
    {
        DB::table('monitors as m')->join('streams as s', 's.id', '=', 'm.stream_id')
            ->select('m.*', 's.project_id', 's.heartbeat')->chunkById(100, function ($monitors) {
                foreach ($monitors as $m) {
                    $cutoff = now()->subMinutes($m->minutes);
                    if ($m->kind === 'count') {
                        $levels = array_slice(self::LEVELS, array_search($m->level, self::LEVELS, true));
                        $matches = self::search(self::events($m->project_id), $m->geo_query ?? '')->where('s.id', $m->stream_id)
                            ->whereIn('e.level', $levels)
                            ->when($m->environment !== null, fn ($q) => $q->where('e.environment', $m->environment));
                        $window = (clone $matches)->where('e.received','>',$cutoff);
                        if ($m->geo_group) {
                            $country = Explorer::column('geo.country_code');
                            $window->whereRaw("$country is not null");
                            if ($m->geo_group === 'new') {
                                $past = $matches->whereBetween('e.received',[$cutoff->copy()->subDays(30),$cutoff])
                                    ->whereRaw("$country is not null")->selectRaw("$country as code")->distinct()->pluck('code');
                                $window->whereNotIn(DB::raw($country),$past);
                            }
                            $firing = $window->selectRaw("$country as code")->groupByRaw($country)->havingRaw('count(*) >= ?',[(int)$m->threshold])->first() !== null;
                        } else {
                            $firing = $window->count() >= $m->threshold;
                        }
                    } else {
                        $stamp = $m->kind === 'heartbeat' ? $m->heartbeat : $m->last_ping;
                        $firing = $m->failed || max($stamp ?? '', $m->created_at) <= $cutoff->toDateTimeString();
                    }
                    if ($firing === (bool) $m->firing) {
                        continue;
                    }
                    DB::transaction(function () use ($m, $firing) {
                        if (! DB::table('monitors')->where('id', $m->id)->where('firing', ! $firing)->update(['firing' => $firing, 'changed_at' => now()])) {
                            return;
                        }
                        Notices::publish($m->project_id, $firing ? 'Monitor triggered' : 'Monitor recovered', monitor: $m->name);
                        $critical = $m->kind !== 'count' || in_array($m->level, ['critical', 'alert', 'emergency']);
                        $subs = DB::table('subscriptions')->where('project_id', $m->project_id)->where('monitor_alerts', true)->when(! $critical, fn ($q) => $q->where('critical', false));
                        foreach ($subs->pluck('id') as $id) {
                            DB::table('monitor_notices')->updateOrInsert(['monitor_id' => $m->id, 'subscription_id' => $id], ['firing' => $firing, 'created_at' => now()]);
                        }
                    });
                }
            }, 'm.id', 'id');
    }

    public static function deliver(): void
    {
        foreach (DB::table('monitor_notices')->orderBy('id')->limit(50)->get() as $notice) {
            $monitor = DB::table('monitors')->find($notice->monitor_id);
            $sub = DB::table('subscriptions')->find($notice->subscription_id);
            if ($monitor && $sub && $sub->monitor_alerts && DB::table('streams')->where('project_id', $sub->project_id)->where('id', $monitor->stream_id)->exists()) {
                Alerts::send($sub, false, $notice->firing ? 'Monitor triggered' : 'Monitor recovered', $monitor->name);
            }
            DB::table('monitor_notices')->where('id',$notice->id)->where('firing',$notice->firing)->delete();
        }
    }
}
