<?php

namespace App;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class Insights
{
    private const ERRORS = ['error', 'critical', 'alert', 'emergency'];

    private static function events(int $project, CarbonImmutable $end)
    {
        return Operations::events($project)->where('s.deleting', false)
            ->where('e.received', '>', $end->subMinutes(10))->where('e.received', '<=', $end);
    }

    private static function signals(int $project, CarbonImmutable $end): array
    {
        $current = self::events($project, $end);
        $history = Operations::events($project)->where('s.deleting', false)
            ->where('e.received', '>', $end->subMinutes(70))->where('e.received', '<=', $end->subMinutes(10));
        $previous = $history->count();
        $volume = (clone $current)->count();
        $average = $previous / 6;
        $change = null;
        $ready = $previous && (clone $history)->where('e.received', '<=', $end->subMinutes(60))->exists();
        if ($ready) {
            if ($volume >= max(30, 3 * $average)) {
                $change = 'Volume spike';
            } elseif ($average >= 30 && $volume <= $average / 4) {
                $change = 'Volume drop';
            }
        }
        $failures = $current->where(function ($q) {
            $q->where('e.http_status', 401);
            foreach (['failed password', 'failed login', 'login failed', 'authentication failed', 'échec de connexion', 'Échec de connexion', 'invalid credentials'] as $term) {
                $q->orWhereRaw('lower(coalesce(i.summary,e.message)) like ?', ['%'.$term.'%']);
            }
        })->selectRaw('count(*) as failures, count(distinct e.field_ip) as ips, max(e.id) as sample')->first();

        return ['volume' => $volume, 'average' => $ready ? round($average, 1) : null, 'change' => $change,
            'failures' => (int) $failures->failures, 'ips' => (int) $failures->ips, 'sample' => $failures->sample,
            'suspicious' => $failures->failures >= 10];
    }

    public static function scan(): void
    {
        $end = CarbonImmutable::now();
        DB::table('projects')->where('deleting', false)->whereExists(function ($q) use ($end) {
            $q->from('streams as s')->join('issues as i', 'i.stream_id', 's.id')->join('events as e', 'e.issue_id', 'i.id')
                ->whereColumn('s.project_id', 'projects.id')->where('s.deleting', false)->where('e.received', '>', $end->subMinutes(70));
        })->chunkById(50, function ($projects) use ($end) {
            foreach ($projects as $project) {
                Investigation::notify($project->id);
                $signals = self::signals($project->id, $end);
                foreach ([$signals['change'], $signals['suspicious'] ? 'Repeated authentication failures' : null] as $kind) {
                    if (! $kind || DB::table('notices')->where('project_id', $project->id)->where('kind', $kind)
                        ->where('created_at', '>', $end->subHour())->exists()) {
                        continue;
                    }
                    $description = $kind === $signals['change']
                        ? $signals['average'].' → '.$signals['volume'].' / 10 min'
                        : $signals['failures'].' / 10 min · '.$signals['ips'].' IP';
                    Notices::publish($project->id, $kind, monitor: $description);
                }
            }
        });
    }

    public static function report(User $user, int $project): array
    {
        abort_unless(Alerts::projects($user)->where('deleting', false)->find($project), 403);
        $end = CarbonImmutable::now();
        $recent = self::events($project, $end);
        $errors = (clone $recent)->whereIn('e.level', self::ERRORS);
        $groups = (clone $errors)->groupBy('e.issue_id', 's.name', 'e.environment')
            ->selectRaw('e.issue_id, s.name as stream, e.environment, count(*) as hits, max(e.id) as sample')
            ->orderByDesc('hits')->orderByDesc('sample')->limit(51)->get();
        $top = $groups->take(50);
        $prior = DB::table('events')->whereIn('issue_id', $top->pluck('issue_id'))->whereIn('level', self::ERRORS)
            ->where('received', '<=', $end->subMinutes(10))->distinct()->pluck('issue_id')->flip();
        $messages = Operations::events($project)->whereIn('e.id', $top->pluck('sample'))
            ->selectRaw('e.id, coalesce(i.summary,e.message) as content')->get()->pluck('content', 'id');
        foreach ($top as $group) {
            $group->first_retained = ! $prior->has($group->issue_id);
            $group->message = $messages[$group->sample] ?? '';
        }
        // A display-only grouping. Never merge the underlying incidents.
        $patterns = $top->groupBy(function ($group) {
            $template = preg_replace('/\b(?:[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}|[a-f0-9]{16,}|[0-9]+)\b/i', '#', $group->message);

            return json_encode([$group->stream, $group->environment, $template]);
        })->map(function ($set) {
            foreach ($set as $example) {
                $example->message = mb_substr($example->message, 0, 200);
            }

            return ['hits' => $set->sum('hits'), 'variants' => $set->count(),
                'first_retained' => $set->every('first_retained'), 'examples' => $set->values()->all()];
        })->sortByDesc('hits')->values();
        $deployments = DB::table('deployments as d')->join('streams as s', 's.id', 'd.stream_id')
            ->where('s.project_id', $project)->where('s.deleting', false)->whereBetween('d.created_at', [$end->subDays(7), $end])
            ->latest('d.created_at')->limit(5)->get(['d.stream_id', 's.name as stream', 'd.environment', 'd.release_name', 'd.created_at']);
        foreach ($deployments as $deployment) {
            $at = CarbonImmutable::parse($deployment->created_at);
            $seconds = min(1800, (int) $at->diffInSeconds($end));
            $deployment->seconds = $seconds;
            $base = Operations::events($project)->where('s.id', $deployment->stream_id)->where('e.environment', $deployment->environment)
                ->whereIn('e.level', self::ERRORS);
            $deployment->before = (clone $base)->where('e.received', '>=', $at->subSeconds($seconds))->where('e.received', '<', $at)->count();
            $deployment->after = $base->where('e.received', '>=', $at)->where('e.received', '<', $at->addSeconds($seconds))->count();
        }

        return ['utc' => $end->toDateTimeString(), 'signals' => self::signals($project, $end),
            'errors' => $errors->count(), 'groups' => $patterns->all(), 'limited' => $groups->count() > 50,
            'deployments' => $deployments->all()];
    }

    public static function correlations(User $user, int $project, bool $mcp = false): array
    {
        $allowed = Intelligence::allowed($user, $mcp);
        abort_unless((clone $allowed)->find($project), 403);
        $end = CarbonImmutable::now();
        $ids = self::events($project, $end)->whereNotNull('e.request_id')->groupBy('e.request_id')
            ->orderByRaw('max(e.id) desc')->limit(100)->pluck('e.request_id');
        $rows = DB::table('events as e')->join('issues as i', 'i.id', 'e.issue_id')->join('streams as s', 's.id', 'i.stream_id')
            ->join('projects as p', 'p.id', 's.project_id')->whereIn('s.project_id', $allowed->select('id'))
            ->where('s.deleting', false)->whereBetween('e.received', [$end->subMinutes(10), $end])
            ->whereIn('e.request_id', $ids)->groupBy('e.request_id', 's.id', 's.name', 'p.id', 'p.name')
            ->selectRaw('e.request_id, s.id as stream_id, s.name as stream, p.id as application_id, p.name as application, count(*) as hits, max(e.id) as sample')
            ->orderByDesc('sample')->limit(500)->get();

        return $rows->groupBy('request_id')->filter(fn ($set) => $set->count() > 1 && $set->contains('application_id', $project))
            ->take(20)->map(fn ($set) => ['request_id' => $set->first()->request_id, 'sources' => $set->all()])->values()->all();
    }
}
