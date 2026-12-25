<?php

namespace App;

use Illuminate\Support\Facades\DB;

final class Waves
{
    public static function hold(object $agent, string $target): ?string
    {
        if (isset($agent->window_start) && (now('UTC')->hour - $agent->window_start + 24) % 24 >= $agent->window_hours) {
            return 'Outside maintenance window';
        }
        if (($agent->cohort ?? '') === '' || $agent->wave === 1) {
            return null;
        }
        $prior = DB::table('agents')->where('cohort', $agent->cohort)->where('wave', '<', $agent->wave)->get(['id', 'version', 'seen']);
        foreach ($prior as $host) {
            if (! $host->seen || $host->seen < now()->subMinutes(3)->toDateTimeString() || ! version_compare($host->version ?? '0', $target, '>=')) {
                return 'Waiting for earlier waves';
            }
        }
        $jobs = DB::table('agent_jobs')->whereIn('agent_id', $prior->pluck('id'))->where('kind', 'update')->where('target', $target)
            ->whereIn('id', DB::table('agent_jobs')->selectRaw('max(id)')->where('kind', 'update')->where('target', $target)->groupBy('agent_id'));
        if ($jobs->where('state', '!=', 'success')->exists()) {
            return 'Waiting for earlier waves';
        }

        return null;
    }

    public static function sample(): void
    {
        $now = now()->startOfMinute();
        DB::table('agents')->whereNotNull('reported_config')->where('seen', '>=', $now->copy()->subMinutes(3))->select(['id', 'reported_config'])->chunkById(100, function ($hosts) use ($now) {
            foreach ($hosts as $host) {
                $data = json_decode($host->reported_config, true);
                if (! isset($data['used'],$data['ceiling'])) {
                    continue;
                }
                DB::table('buffer_samples')->insertOrIgnore(['agent_id' => $host->id, 'sampled' => $now, 'used' => $data['used'], 'capacity' => max(1, (int) ($data['ceiling'] * (($data['values']['buffer_percent'] ?? 100) / 100)))]);
            }
        });
        DB::table('buffer_samples')->where('sampled', '<', $now->subDays(7))->delete();
    }

    public static function history(int $agent, int $hours = 24)
    {
        return DB::table('buffer_samples')->where('agent_id', $agent)->where('sampled', '>=', now()->subHours($hours))->orderBy('sampled')->get(['sampled', 'used', 'capacity']);
    }
}
