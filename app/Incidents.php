<?php

namespace App;

use Illuminate\Support\Facades\DB;

class Incidents
{
    public static function history(int $id, string $action, ?string $note = null, ?int $actor = null): void
    {
        DB::table('incident_history')->insert(['issue_id' => $id, 'action' => $action, 'note' => $note, 'user_id' => $actor, 'created_at' => now()]);
    }

    private static function deployment($issue)
    {
        return DB::table('deployments')->where('stream_id', $issue->stream_id)->where('environment', $issue->environment)->latest('id')->first();
    }

    public static function transition($issue, string $status, ?int $actor = null, ?int $hours = null, ?string $reason = null): void
    {
        $deployment = in_array($status, ['waiting', 'resolved']) ? self::deployment($issue) : null;
        $release = $status === 'waiting' ? ($deployment?->release_name ?? DB::table('events')->where('issue_id', $issue->id)->latest('id')->value('release_name')) : null;
        $until = $hours ? now()->addHours($hours) : null;
        DB::table('issues')->where('id', $issue->id)->update([
            'status' => $status, 'escalate_due'=>null, 'muted_until' => $until, 'waiting_release' => $release, 'regression' => false,
            'resolved_deploy' => $status === 'resolved' ? ($deployment?->id ?? 0) : null,
        ]);
        self::history($issue->id, $reason ?? $status, $until?->toDateTimeString() ?? $deployment?->release_name, $actor);
    }

    public static function receive($issue, $project, array $event, bool $created): bool
    {
        $rank = (int) array_search($event['level'], Operations::LEVELS, true);
        $data = ['last_seen' => now(), 'severity' => $rank, 'environment' => $event['environment'] ?? 'production'];
        $trigger = false;
        if ($rank >= $project->incident_rank) {
            if ($created) {
                $trigger = true;
                self::history($issue->id, 'open');
            } elseif ($issue->status === 'resolved' || ($issue->muted_until && $issue->muted_until <= now()->toDateTimeString())) {
                $deploy = self::deployment($issue);
                $regression = $issue->status === 'resolved' && $deploy && $deploy->id > ($issue->resolved_deploy ?? 0)
                    && ($event['release'] ?? null) === $deploy->release_name;
                $data += ['status' => 'open', 'muted_until' => null, 'regression' => $regression];
                self::history($issue->id, $regression ? 'regression' : 'reopened', $regression ? $deploy->release_name : null);
                $trigger = true;
            }
        }
        if ($trigger && ($project->unclaimed_minutes ?? 0)) {
            $data['escalate_due'] = now()->addMinutes($project->unclaimed_minutes);
        }
        DB::table('issues')->where('id', $issue->id)->update($data);

        if ($trigger) {
            Notices::publish($project->id, $created ? 'New incident' : (($data['regression'] ?? false) ? 'Regression' : 'Incident reopened'), $issue->id);
        }

        return $trigger;
    }

    public static function deployed(int $stream, array $data): void
    {
        DB::transaction(function () use ($stream, $data) {
            $id = DB::table('deployments')->insertGetId(['stream_id' => $stream, 'release_name' => $data['release'], 'environment' => $data['environment'], 'created_at' => now()]);
            $waiting = DB::table('issues')->where('stream_id', $stream)->where('environment', $data['environment'])->where('status', 'waiting')
                ->where(fn ($q) => $q->whereNull('waiting_release')->orWhere('waiting_release', '!=', $data['release']))->lockForUpdate()->get();
            foreach ($waiting as $issue) {
                DB::table('issues')->where('id', $issue->id)->update(['status' => 'resolved', 'waiting_release' => null, 'resolved_deploy' => $id - 1]);
                self::history($issue->id, 'deployed', $data['release']);
            }
        });
    }

    public static function maintain(): void
    {
        foreach (DB::table('projects')->get(['id', 'incident_rank', 'resolve_days']) as $app) {
            $streams = DB::table('streams')->where('project_id', $app->id)->select('id');
            $base = DB::table('issues')->whereIn('stream_id', $streams)->where('severity', '>=', $app->incident_rank);
            $expired = (clone $base)->where('status', 'ignored')->where('muted_until', '<=', now());
            self::process($expired, 'open', 'unmuted');
            if ($app->resolve_days) {
                self::process($base->whereIn('status', ['open', 'working'])->where('last_seen', '<=', now()->subDays($app->resolve_days)), 'resolved', 'automatic');
            }
        }
    }

    private static function process($query, string $state, string $action): void
    {
        $query->chunkById(100, function ($rows) use ($query, $state, $action) {
            DB::transaction(function () use ($rows, $query, $state, $action) {
                foreach ((clone $query)->whereIn('id',$rows->pluck('id'))->lockForUpdate()->get() as $row) {
                    self::transition($row,$state,null,null,$action);
                }
            });
        });
    }
}
