<?php

namespace App;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class Fleet
{
    public static function ready($agent): bool
    {
        return $agent->updater && version_compare($agent->version ?? '', '0.5.0', '>=');
    }

    public static function hasProof(array $release): bool
    {
        return ! empty($release['bundle']) && ! empty($release['attestation']);
    }

    public static function check(): bool
    {
        $client = Http::acceptJson()->withoutRedirecting()->timeout(10);
        if ($token = config('instance.github')) {
            $client = $client->withToken($token);
        }
        $data = rescue(fn () => $client->get('https://api.github.com/repos/pokertour/Logivelle-Agent/releases/latest')->throw()->json(), [], false);
        $tag = $data['tag_name'] ?? '';
        if (! preg_match('/^v(\d+\.\d+\.\d+)$/D', $tag, $m) || ! empty($data['prerelease']) || ! empty($data['draft'])) {
            return false;
        }
        $release = ['version' => $m[1], 'checked' => now()->toDateTimeString()];
        if (preg_match('/<!-- logivelle-sigstore-v2:([A-Za-z0-9+\/=]+)\.([A-Za-z0-9+\/=]+) -->/', $data['body'] ?? '', $match)) {
            $release['bundle'] = $match[1];
            $release['attestation'] = $match[2];
        }
        Instance::put('agent_release', $release);

        return true;
    }

    public static function dedicated($agent, int $project): bool
    {
        return $agent->dedicated_to === $project && ! DB::table('agent_routes as r')->join('streams as s', 'r.stream_id', 's.id')->where('r.agent_id', $agent->id)->where('s.project_id', '!=', $project)->exists();
    }

    public static function queue($agent, array $release, bool $manual = false): bool
    {
        $target = $release['version'] ?? '';
        if (! self::ready($agent) || ! self::hasProof($release) || ! $agent->version || ! version_compare($target, $agent->version, '>')) {
            return false;
        }
        if (! $manual) {
            if ($agent->policy === 'manual') {
                return false;
            }
            if ($agent->policy === 'scheduled' && ($agent->weekday !== now()->isoWeekday() || $agent->hour !== now()->hour)) {
                return false;
            }
            if (DB::table('agent_jobs')->where(['agent_id' => $agent->id, 'kind' => 'update', 'target' => $target])->exists()) {
                return false;
            }
        }
        if (self::pending($agent->id)->exists()) {
            return false;
        }
        DB::table('agent_jobs')->insert(['agent_id' => $agent->id, 'kind' => 'update', 'target' => $target, 'created_at' => now(), 'updated_at' => now()]);

        return true;
    }

    public static function pending(int $id)
    {
        return DB::table('agent_jobs')->where('agent_id', $id)->whereIn('state', ['queued', 'running']);
    }

    public static function finish($job, string $state): void
    {
        if (! self::pending($job->agent_id)->where('id', $job->id)->update(['state' => $state, 'updated_at' => now()])) {
            return;
        }
        DB::table('users')->where('admin', true)->where('suspended', false)->orderBy('id')->eachById(function ($user) use ($job) {
            // Admin-only update alerts are separate from application notices.
            DB::table('agent_alerts')->insert(['user_id' => $user->id, 'job_id' => $job->id]);
        });
    }

    public static function sync($agent, array $data): ?array
    {
        return DB::transaction(function () use ($agent, $data) {
            $agent = DB::table('agents')->lockForUpdate()->find($agent->id) ?? abort(401);
            $job = self::pending($agent->id)->first();
            if ($job && $job->state === 'running') {
                if (($data['result']['id'] ?? null) === $job->id) {
                    $state = $data['result']['state'];
                    if ($state === 'success' && $job->kind === 'update' && $job->target !== $agent->version) {
                        $state = 'failed';
                    }
                    self::finish($job, $state);
                } elseif ($job->kind === 'restart' && (! $job->project_id || ! self::dedicated($agent, $job->project_id))) {
                    self::finish($job, 'cancelled');
                } elseif ($job->updated_at < now()->subMinutes(10)->toDateTimeString()) {
                    self::finish($job, 'timeout');
                } else {
                    return ['id' => $job->id, 'kind' => $job->kind, 'target' => $job->target];
                }

                return null;
            }
            $release = Instance::get('agent_release');
            if (! $job && self::queue($agent, $release)) {
                $job = self::pending($agent->id)->first();
            }
            if (! $job) {
                return null;
            }
            if (($job->kind === 'restart' && (! $job->project_id || ! self::dedicated($agent, $job->project_id))) ||
            ($job->kind === 'update' && (! self::ready($agent) || ! self::hasProof($release) || $job->target !== $release['version'] || ! version_compare($job->target, $agent->version, '>')))) {
                self::finish($job, 'cancelled');

                return null;
            }
            if ($job->kind === 'update' && Waves::hold($agent, $job->target)) {
                return null;
            }
            DB::table('agent_jobs')->where('id', $job->id)->update(['state' => 'running', 'updated_at' => now()]);

            return ['id' => $job->id, 'kind' => $job->kind, 'target' => $job->target];
        });
    }
}
