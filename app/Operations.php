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

    public static function intervals($recent, \Carbon\CarbonImmutable $start, int $width)
    {
        $epoch = match (DB::getDriverName()) {
            'sqlite' => "cast(strftime('%s', e.received) as integer)",
            'pgsql' => 'extract(epoch from e.received)',
            default => "timestampdiff(second, '1970-01-01', e.received)",
        };
        $bucket = DB::getDriverName() === 'sqlite'
            ? "cast(($epoch - {$start->timestamp}) / $width as integer)"
            : "floor(($epoch - {$start->timestamp}) / $width)";
        return (clone $recent)->selectRaw("$bucket as slot,
            sum(case when e.level in ('debug','info','notice') then 1 else 0 end) as informational,
            sum(case when e.level='warning' then 1 else 0 end) as warnings,
            count(*) as amount,
            count(distinct case when i.severity>=p.incident_rank then i.id end) as groups_seen,
            count(distinct case when i.severity>=p.incident_rank and i.status in ('open','working','waiting') then i.id end) as pending")
            ->groupByRaw($bucket)->get();
    }

    public static function volumeByStream(int $project)
    {
        return self::events($project)->groupBy('s.id', 's.name')
            ->selectRaw('s.id,s.name,count(*) as amount,sum(e.wire_bytes) as volume,sum(case when e.block_id is null then e.json_bytes else 0 end) as pending,
                sum(case when e.received >= ? then e.wire_bytes else 0 end) as weekly', [now()->subDays(7)])
            ->orderByDesc('volume')->get();
    }

    public static function dashboardStats($query): object
    {
        return $query->selectRaw("count(*) total, count(distinct case when i.severity>=p.incident_rank then i.id end) groups_count, count(distinct case when i.severity>=p.incident_rank and i.status in ('open','working','waiting') then i.id end) pending, count(case when e.level in ('error','critical','alert','emergency') then 1 end) as errors")->first();
    }

    public static function evaluate(object $m): array
    {
        $reason = [];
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
                $highest = $window->selectRaw("$country as code, count(*) as hits")->groupByRaw($country)->orderByDesc('hits')->first();
                $count = (int) ($highest->hits ?? 0);
                $reason['country'] = $highest->code ?? null;
            } else {
                $count = $window->count();
            }
            $threshold = $m->threshold;
            if ($m->multiplier) {
                $past = $matches->where('e.received','>',$cutoff->copy()->subMinutes(6*$m->minutes))->where('e.received','<=',$cutoff);
                $total = $past->count();
                $reason['baseline'] = round($total/6,2);
                $threshold = max($threshold, (int) ceil($total*$m->multiplier/6));
            }
            $reason += ['count'=>$count, 'threshold'=>$threshold];
            $firing = $count >= $threshold;
        } elseif ($m->kind === 'silence') {
            $stamp = self::events($m->project_id)->where('s.id',$m->stream_id)->max('e.received');
            $reason = ['last_signal'=>$stamp,'failed'=>false];
            $firing = max($stamp ?? '', $m->created_at) <= $cutoff->toDateTimeString();
        } else {
            $stamp = $m->kind === 'heartbeat' ? $m->heartbeat : $m->last_ping;
            $reason = ['last_signal'=>$stamp,'failed'=>(bool)$m->failed];
            $firing = $m->failed || max($stamp ?? '', $m->created_at) <= $cutoff->toDateTimeString();
        }
        return [$firing,$reason];
    }

    public static function check(): void
    {
        DB::table('monitors as m')->join('streams as s', 's.id', '=', 'm.stream_id')
            ->select('m.*', 's.project_id', 's.heartbeat')->chunkById(100, function ($monitors) {
                foreach ($monitors as $m) {
                    if (MonitorPolicy::muted($m) || Alerts::paused($m->project_id,$m->stream_id)) {
                        continue;
                    }
                    [$firing,$reason] = self::evaluate($m);
                    MonitorPolicy::transition($m, $firing, $reason);
                }
            }, 'm.id', 'id');
    }

    public static function deliver(): void
    {
        foreach (DB::table('monitor_notices')->orderBy('id')->limit(50)->get() as $notice) {
            $monitor = DB::table('monitors')->find($notice->monitor_id);
            $sub = DB::table('subscriptions')->find($notice->subscription_id);
            if ($monitor && !MonitorPolicy::muted($monitor) && $sub && $sub->monitor_alerts && !Alerts::paused($sub->project_id,$monitor->stream_id) && DB::table('streams')->where('project_id', $sub->project_id)->where('id', $monitor->stream_id)->exists()) {
                Alerts::send($sub, false, $notice->escalated ? 'Monitor escalated' : ($notice->firing ? 'Monitor triggered' : 'Monitor recovered'), $monitor->name, monitorId: $monitor->id);
            }
            DB::table('monitor_notices')->where('id',$notice->id)->where('firing',$notice->firing)->where('escalated',$notice->escalated)->delete();
        }
    }
}
