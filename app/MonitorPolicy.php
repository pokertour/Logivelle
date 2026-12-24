<?php

namespace App;

use Illuminate\Support\Facades\DB;

final class MonitorPolicy
{
    public static function muted(object $m): bool
    {
        $now = now()->toDateTimeString();

        return $m->mute_from && $m->mute_from <= $now && $now < $m->mute_until;
    }

    public static function transition(object $m, bool $firing, array $reason): void
    {
        $escalate = $firing && $m->firing && $m->escalate_after && ! $m->escalated_at
            && $m->changed_at && $m->changed_at <= now()->subMinutes($m->escalate_after)->toDateTimeString();
        if (! $escalate && $firing === (bool) $m->firing) {
            return;
        }

        DB::transaction(function () use ($m, $firing, $escalate, $reason) {
            $row = DB::table('monitors')->where('id', $m->id)->lockForUpdate()->first();
            if (! $row || self::muted($row) || $row->firing !== $m->firing || $row->changed_at !== $m->changed_at || $row->escalated_at !== $m->escalated_at) {
                return;
            }
            $label = $escalate ? 'Monitor escalated' : ($firing ? 'Monitor triggered' : 'Monitor recovered');
            $updates = $escalate ? ['escalated_at' => now()] : ['changed_at' => now(), 'firing' => $firing, 'escalated_at' => null];
            $history = json_decode($row->transitions ?? '[]', true);
            $limited = ! $escalate && ($firing
                ? $row->cooldown && $row->last_trigger && $row->last_trigger > now()->subMinutes($row->cooldown)->toDateTimeString()
                : ($history[0]['limited'] ?? false));
            array_unshift($history, ['utc' => now()->toDateTimeString(), 'action' => $label, 'limited' => $limited] + $reason);
            $updates['transitions'] = json_encode(array_slice($history, 0, 30), JSON_THROW_ON_ERROR);
            if ($firing && ! $escalate && ! $limited) {
                $updates['last_trigger'] = now();
            }
            DB::table('monitors')->where('id', $m->id)->update($updates);
            if ($limited) {
                return;
            }
            Notices::publish($m->project_id, $label, monitor: $m->name);
            $critical = $escalate || $row->escalated_at || $m->kind !== 'count' || in_array($m->level, ['critical', 'alert', 'emergency']);
            $subs = DB::table('subscriptions')->where('project_id', $m->project_id)->where('monitor_alerts', true)
                ->when(! $critical, fn ($q) => $q->where('critical', false));
            foreach ($subs->pluck('id') as $id) {
                DB::table('monitor_notices')->updateOrInsert(['monitor_id' => $m->id, 'subscription_id' => $id],
                    ['firing' => $firing, 'escalated' => $escalate, 'created_at' => now()]);
            }
        });
    }
}
