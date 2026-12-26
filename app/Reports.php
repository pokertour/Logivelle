<?php

namespace App;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class Reports
{
    public const PERIODS = ['daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly'];

    public static function boundary(string $cadence, ?string $date = null): CarbonImmutable
    {
        $day = ($date ? CarbonImmutable::parse($date, 'UTC') : now('UTC')->toImmutable())->startOfDay();

        return match ($cadence) {
            'daily' => $day,
            'weekly' => $day->startOfWeek(1),
            'monthly' => $day->startOfMonth(),
        };
    }

    public static function next(string $cadence, int $hour): CarbonImmutable
    {
        $at = self::boundary($cadence)->setHour($hour);
        if ($at->isFuture()) {
            return $at;
        }

        return match ($cadence) {
            'daily' => $at->addDay(), 'weekly' => $at->addWeek(), 'monthly' => $at->addMonth(),
        };
    }

    public static function build(User $user, int $project, string $cadence, bool $compare = true, ?string $date = null, bool $rankings = true): array
    {
        $allowed = Alerts::projects($user)->where('deleting', false);
        $name = $project ? (clone $allowed)->where('id', $project)->value('name') : null;
        abort_if($project && $name === null, 403);
        $end = self::boundary($cadence, $date);
        $start = self::boundary($cadence, $end->subDay()->toDateString());
        $previous = self::boundary($cadence, $start->subDay()->toDateString());
        $base = DB::table('events as e')->join('issues as i', 'i.id', 'e.issue_id')
            ->join('streams as s', 's.id', 'i.stream_id')->join('projects as p', 'p.id', 's.project_id')
            ->whereIn('p.id', $allowed->select('id'))->where('s.deleting', false)
            ->when($project, fn ($q) => $q->where('p.id', $project));
        $errors = "e.level in ('error','critical','alert','emergency')";
        $incident = 'case e.level ';
        foreach (Operations::LEVELS as $n => $level) {
            $incident .= "when '$level' then $n ";
        }
        $incident .= 'else -1 end >= p.incident_rank';
        $metrics = "count(*) as events, count(case when $errors then 1 end) as errors, count(distinct case when $incident then i.id end) as incidents";
        $current = (clone $base)->where('e.received', '>=', $start)->where('e.received', '<', $end);
        $report = [
            'application' => $name, 'cadence' => $cadence, 'from' => $start->toDateString(), 'until' => $end->toDateString(),
            'current' => (array) (clone $current)->selectRaw($metrics)->first(),
            'previous' => $compare ? (array) (clone $base)->where('e.received', '>=', $previous)->where('e.received', '<', $start)->selectRaw($metrics)->first() : null,
            'previous_from' => $compare ? $previous->toDateString() : null,
        ];
        if (! $rankings) {
            return $report;
        }
        $dimension = $project ? 's' : 'p';
        $report['sources'] = (clone $current)->selectRaw("$dimension.name as name,$metrics")
            ->groupBy("$dimension.id", "$dimension.name")->orderByDesc('errors')->orderByDesc('events')->orderBy("$dimension.id")->limit(10)->get();
        foreach (['errors' => $errors, 'incidents' => $incident] as $key => $condition) {
            $report['top_'.$key] = (clone $current)->whereRaw($condition)
                ->selectRaw('p.id as project_id,p.name as application,s.name as stream,i.id as issue_id,count(*) as hits')
                ->groupBy('p.id', 'p.name', 's.name', 'i.id')->orderByDesc('hits')->orderByDesc('i.id')->limit(5)->get();
        }

        return $report;
    }

    public static function run(): void
    {
        foreach (DB::table('report_schedules')->where('next_at', '<=', now())->orderBy('next_at')->limit(25)->get() as $row) {
            $next = self::next($row->cadence, $row->hour);
            if (! DB::table('report_schedules')->where('id', $row->id)->where('next_at', $row->next_at)->update(['next_at' => $next])) {
                continue;
            }
            $sub = DB::table('subscriptions')->find($row->subscription_id);
            if (! $sub) {
                continue;
            }
            try {
                Alerts::send($sub, label: 'Activity report', reportKey: $row->cadence.'|'.self::boundary($row->cadence)->toDateString().'|'.(int) $row->compare);
            } catch (\Throwable) {
                logger()->warning('Report processing failed', ['schedule_id' => $row->id]);
            }
        }
    }

    public static function message(User $user, object $sub, string $key): string
    {
        [$cadence,$date,$compare] = explode('|', $key);
        $data = self::build($user, $sub->project_id, $cadence, (bool) $compare, $date, false);
        $locale = $user->locale ?? 'fr';
        $lines = [$data['application'].' · '.__(self::PERIODS[$cadence], [], $locale),
            $data['from'].' – '.CarbonImmutable::parse($data['until'])->subDay()->toDateString().' UTC'];
        foreach ($data['current'] as $metric => $total) {
            $delta = $total - ($data['previous'][$metric] ?? 0);
            $lines[] = __(ucfirst($metric), [], $locale).'  '.$total.($compare ? sprintf(' (%+d)', $delta) : '');
        }
        $lines[] = rtrim(config('app.url'), '/').'/reports?'.http_build_query(['application' => $sub->project_id, 'cadence' => $cadence, 'date' => $date, 'compare' => (int) $compare]);

        return implode("\n",$lines);
    }
}
