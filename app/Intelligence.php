<?php

namespace App;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class Intelligence
{
    private const IDS = ['context.trace_id', 'tags.trace_id', 'context.correlation_id', 'tags.correlation_id'];
    private const ERRORS = ['error', 'critical', 'alert', 'emergency'];

    // Apply the target's MCP policy too, even when the caller belongs to both projects.
    public static function allowed(User $user, bool $mcp)
    {
        $allowed = Alerts::projects($user)->where('deleting', false);
        if ($mcp && DB::table('privacy_settings')->exists()) {
            $ids = (clone $allowed)->pluck('id')->filter(fn ($id) => Privacy::mcp($id) === 'Original');
            $allowed->whereIntegerInRaw('id', $ids);
        }

        return $allowed;
    }

    private static function fields($event): array
    {
        return json_decode($event->facets ?? '{}', true) ?: [];
    }

    private static function keys($event): array
    {
        $fields = self::fields($event);

        return array_unique(array_filter([$event->request_id, ...array_intersect_key($fields, array_flip(self::IDS))],
            fn ($key) => is_string($key) && preg_match('/^[a-zA-Z0-9._:-]{1,128}$/D', $key) && ! preg_match('/^(0+|null|unknown|none|-)$/iD', $key)));
    }

    public static function timeline(User $user, int $project, int $id, bool $nearby = false, bool $mcp = false, bool $exact = false): ?array
    {
        $allowed = self::allowed($user, $mcp);
        if (! (clone $allowed)->find($project)) {
            return null;
        }
        $seed = Operations::events($project)->where('s.deleting', false)->where('e.id', $id)->first(['e.id', 'e.environment', 'e.received', 'e.request_id', 'e.facets', 'e.field_user', 'e.field_ip']);
        if (! $seed) {
            return null;
        }
        $at = CarbonImmutable::parse($seed->received);
        $keys = self::keys($seed);
        $nearby = $nearby && ! $exact;
        $ip = ! $exact && filter_var($seed->field_ip, FILTER_VALIDATE_IP) ? $seed->field_ip : null;
        $account = $exact ? null : $seed->field_user;
        if (! $account || preg_match('/^(?:\[.*\]|unknown|null|anonymous|guest|ip_[0-9a-f]{24}|user_[0-9a-f]{24}|email_[0-9a-f]{24})$/iD', $account)) {
            $account = null;
        }
        $query = DB::table('events as e')->join('issues as i', 'i.id', 'e.issue_id')->join('streams as s', 's.id', 'i.stream_id')->join('projects as p', 'p.id', 's.project_id')
            ->whereIn('s.project_id', $allowed->select('id'))->where('s.deleting', false)->where('e.environment', $seed->environment)
            ->whereBetween('e.received', [$at->subMinutes(5), $at->addMinutes(5)])
            ->selectRaw('e.id,e.received,e.level,e.environment,e.request_id,e.facets,e.field_ip,e.field_user,p.id as project,p.name as application,s.name as stream,coalesce(i.summary,e.message) as message');
        $anchor = (clone $query)->where('e.id', $id)->first();
        if (! $anchor) {
            return null;
        }
        $matches = $query->where('e.id', '<>', $id)->where(function ($q) use ($keys, $at, $account, $ip, $nearby) {
            $q->whereIn('e.request_id', $keys);
            if ($keys) {
                foreach (self::IDS as $name) {
                    $q->orWhereIn(DB::raw(Explorer::column($name)), $keys);
                }
            }
            if ($account || $ip) {
                $q->orWhere(function ($q) use ($at, $account, $ip) {
                    $q->whereBetween('e.received', [$at->subSeconds(30), $at->addSeconds(30)])->where(function ($q) use ($account, $ip) {
                        if ($account) {
                            $q->orWhere('e.field_user', $account);
                        }
                        if ($ip) {
                            $q->orWhere('e.field_ip', $ip);
                        }
                    });
                });
            }
            if ($nearby) {
                $q->orWhereBetween('e.received', [$at->subSeconds(2), $at->addSeconds(2)]);
            }
        })->orderBy('e.received')->orderBy('e.id')->limit(101)->get();
        $rows = [];
        foreach ($matches->take(100)->push($anchor)->sortBy([['received', 'asc'], ['id', 'asc']]) as $event) {
            if ($event->environment !== $seed->environment) {
                continue;
            }
            $delta = CarbonImmutable::parse($event->received)->timestamp - $at->timestamp;
            $reason = match (true) {
                (int) $event->id === $id => 'Selected event',
                (bool) array_intersect($keys, self::keys($event)) => 'Request or trace',
                abs($delta) <= 30 && $account !== null && $account === $event->field_user => 'Same account',
                abs($delta) <= 30 && $ip !== null && $ip === $event->field_ip => 'Same IP',
                $nearby && abs($delta) <= 2 => 'Nearby in time',
                default => null,
            };
            if (! $reason) {
                continue;
            }
            $rows[] = ['id' => $event->id, 'project' => $event->project, 'application' => $event->application, 'stream' => $event->stream, 'utc' => $event->received, 'level' => $event->level, 'reason' => $reason, 'delta' => $delta, 'message' => mb_substr($event->message, 0, 240)];
        }

        $linked = collect($rows)->whereIn('reason', ['Selected event', 'Request or trace']);
        $failure = $linked->first(fn ($row) => in_array($row['level'], self::ERRORS, true));

        return [
            'limited' => $matches->count() > 100, 'events' => $rows,
            'linked_applications' => $linked->pluck('project')->unique()->count(),
            'first_error_id' => $failure['id'] ?? null,
            'span_seconds' => $linked->last()['delta'] - $linked->first()['delta'],
        ];
    }

    public static function anomalies(User $user, int $project): array
    {
        abort_unless(self::allowed($user, false)->find($project), 403);
        $end = CarbonImmutable::now('UTC');
        $base = Operations::events($project)->where('s.deleting', false);
        $window = fn ($to, $minutes) => (clone $base)->where('e.received', '>', $to->subMinutes($minutes))->where('e.received', '<=', $to);
        // Keep counts exact even when the payload sample is capped.
        $totals = fn ($q) => $q->selectRaw("count(*) as volume, min(e.received) as oldest, sum(case when e.level in ('error','critical','alert','emergency') then 1 else 0 end) as errors")->first();
        $now = $totals($window($end, 10));
        $prior = $totals($window($end->subMinutes(10), 60));
        $ready = $prior->volume >= 30 && $prior->oldest <= $end->subMinutes(60)->toDateTimeString();
        $limited = $now->volume > 2000 || $prior->volume > 2000;
        $sample = fn ($q, $size) => $q->orderByDesc('e.received')->orderByDesc('e.id')->limit($size)->get(['e.id', 'e.level', 'e.received', 'e.facets', 's.name as stream']);
        $current = $sample($window($end, 10), $limited || ! $ready ? 30 : 2001);
        $history = $ready && ! $limited ? $sample($window($end->subMinutes(10), 60), 2001) : collect();
        $limited = $limited || $current->count() > 2000 || $history->count() > 2000;
        $recent = $current->take(30)->map(fn ($e) => ['id' => $e->id, 'utc' => $e->received, 'stream' => $e->stream, 'level' => $e->level])->values();
        $signals = [];
        $add = function ($kind, $score, $label, $value, $baseline, $event = null) use (&$signals) {
            $signals[] = compact('kind', 'score', 'label', 'value', 'baseline', 'event');
        };
        $average = $prior->errors / 6;
        if ($ready && $now->errors >= max(5, 3 * $average)) {
            $sampleId = $window($end, 10)->whereIn('e.level', ['error', 'critical', 'alert', 'emergency'])->latest('e.received')->value('e.id');
            if ($sampleId) {
                $add('Error spike', 90, '', (int) $now->errors, round($average, 1), $sampleId);
            }
        }
        if ($ready) {
            $silent = $window($end, 70)->groupBy('s.id', 's.name')
                ->havingRaw('count(*) >= 30 and min(e.received) <= ? and max(e.received) between ? and ?', [$end->subMinutes(60), $end->subMinutes(20), $end->subMinutes(10)])
                ->selectRaw('s.name as stream,count(*) as volume,max(e.id) as sample')->orderByDesc('volume')->limit(31)->get();
            foreach ($silent as $stream) {
                $add('Silent stream', 80, $stream->stream, 0, round($stream->volume / 6, 1), $stream->sample);
            }
        }
        // Never infer absence from an incomplete sample.
        if ($ready && ! $limited) {
            foreach (['exception.class' => 'New exception', 'geo.country_code' => 'New country', 'geo.asn' => 'New ASN'] as $field => $kind) {
                $group = fn ($set) => $set->groupBy(fn ($event) => self::fields($event)[$field] ?? '');
                $before = $group($history)->except('');
                if ($field !== 'exception.class' && $before->isEmpty()) {
                    continue;
                }
                foreach ($group($current)->except('')->sortByDesc(fn ($set) => $set->count()) as $key => $set) {
                    if (! $before->has($key)) {
                        $add($kind, $field === 'exception.class' ? 70 : 40, (string) $key, $set->count(), 0, $set->first()->id);
                    }
                    if (count($signals) > 30) {
                        break;
                    }
                }
            }
        }
        $opened = $window($end, 10)->whereIn('e.level', self::ERRORS)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('incident_history as h')
                ->whereColumn('h.issue_id', 'e.issue_id')->where('h.action', 'open')
                ->where('h.created_at', '>', $end->subMinutes(10))->where('h.created_at', '<=', $end))
            ->groupBy('e.issue_id', 's.name')->selectRaw('s.name as stream,count(*) as hits,min(e.id) as sample')
            ->orderByDesc('hits')->orderBy('e.issue_id')->limit(31)->get();
        foreach ($opened as $incident) {
            $add('New error incident', 72, $incident->stream, (int) $incident->hits, 0, $incident->sample);
        }

        // Group by incident fingerprint through the issue ID, without opening payloads.
        $bursts = $window($end, 10)->whereIn('e.level', self::ERRORS)
            ->groupBy('e.issue_id', 's.name')->havingRaw('count(*) >= 5')
            ->selectRaw('e.issue_id, s.name as stream, count(*) as hits, max(e.id) as sample')
            ->orderByDesc('hits')->orderBy('e.issue_id')->limit(31)->get();
        if ($bursts->isNotEmpty()) {
            $previous = $window($end->subMinutes(10), 60)->whereIn('e.level', self::ERRORS)
                ->whereIn('e.issue_id', $bursts->pluck('issue_id'))->groupBy('e.issue_id')
                ->selectRaw('e.issue_id, count(*) as hits')->pluck('hits', 'issue_id');
            foreach ($bursts as $burst) {
                $reference = ($previous[$burst->issue_id] ?? 0) / 6;
                if ($burst->hits >= 3 * $reference) {
                    $add('Repeated error', 85, $burst->stream, (int) $burst->hits, round($reference, 1), $burst->sample);
                }
            }
        }

        // Empty slots may indicate short retention. Do not treat them as normal traffic.
        $days = [];
        for ($day = 1; $day <= 7; $day++) {
            $days[] = $window($end->subDays($day), 10)->count();
        }
        $active = collect($days)->filter();
        $median = $active->count() >= 5 ? $active->median() : null;
        if ($median >= 10 && $now->volume >= 3 * $median && $current->isNotEmpty()) {
            $add('Daily volume spike', 75, '', (int) $now->volume, $median, $current->first()->id);
        }
        $weeks = [$days[6], $window($end->subWeeks(2), 10)->count()];
        $expected = array_sum($weeks) / 2;
        if (min($weeks) >= 10 && $now->volume >= 3 * $expected && $current->isNotEmpty()) {
            $add('Unusual weekly activity', 65, '', (int) $now->volume, $expected, $current->first()->id);
        }
        $sorted = collect($signals)->sortByDesc('score')->values();

        return ['utc' => $end->toDateTimeString(), 'ready' => $ready, 'daily_slots' => $active->count(), 'daily_median' => $median, 'weekly_ready' => min($weeks) >= 10, 'limited' => $limited || $bursts->count() > 30 || $sorted->count() > 30, 'volume' => (int) $now->volume, 'errors' => (int) $now->errors, 'signals' => $sorted->take(30)->all(), 'recent' => $recent->all()];
    }
}
