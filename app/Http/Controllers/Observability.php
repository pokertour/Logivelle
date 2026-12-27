<?php

namespace App\Http\Controllers;

use App\Alerts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

class Observability
{
    private function counts()
    {
        return DB::table('ingest_counts')->where('hour', '>=', now()->startOfHour()->subHours(23));
    }

    public function health()
    {
        abort_unless(auth()->user()->admin, 403);
        $start = hrtime(true);
        DB::select('select 1');
        $ping = round((hrtime(true) - $start) / 1e6, 2);
        $path = \App\DiskTrend::path();
        $disk = @disk_free_space($path);
        $load = function_exists('sys_getloadavg') ? sys_getloadavg() : false;
        $ram = @file_get_contents('/sys/fs/cgroup/memory.current');
        $limit = @file_get_contents('/sys/fs/cgroup/memory.max');
        $last = cache('scheduler.last');
        $metrics = [
            'Database latency' => $ping.' ms',
            'Scheduler heartbeat' => $last ? now()->setTimestamp($last)->diffForHumans() : __('Unknown'),
            'Disk free' => $disk === false ? '—' : round($disk / 1073741824, 2).' GiB',
            'Host load · 1 min' => $load ? round($load[0], 2) : '—',
            'Container memory' => is_numeric($ram) ? round($ram / 1048576).' MiB'.(is_numeric($limit) ? ' / '.round($limit / 1048576) : '') : '—',
            'PHP memory' => round(memory_get_usage(true) / 1048576, 1).' MiB',
            'Pending alerts' => DB::table('deliveries')->count() + DB::table('monitor_notices')->count(),
            'Archive failures' => DB::table('projects')->whereNotNull('archive_failure')->count(),
        ];
        $counts = $this->counts()->where('stream_id', 0)->groupBy('status')->selectRaw('status,sum(hits) as hits')->pluck('hits', 'status');

        $remaining = $disk === false ? null : \App\DiskTrend::days($disk);
        return view('health', compact('remaining','metrics', 'last', 'counts'));
    }

    public function diagnostics(int $project)
    {
        $app = Alerts::projects(auth()->user())->find($project) ?? abort(403);
        $streams = DB::table('streams')->where('project_id', $project)->orderBy('name')->get(['id', 'name', 'heartbeat', 'key_expires_at', DB::raw('digest is not null as enabled')]);
        $counts = $this->counts()->whereIn('stream_id', $streams->pluck('id'))->groupBy('stream_id', 'status')->selectRaw('stream_id,status,sum(hits) as hits')->get()->groupBy('stream_id');
        $stats = DB::table('events as e')->join('issues as i', 'i.id', 'e.issue_id')->whereIn('i.stream_id', $streams->pluck('id'))->groupBy('i.stream_id')
            ->selectRaw("i.stream_id,max(e.received) as recent,count(*) as total,count(e.block_id) as packed,sum(case when e.parse_state='unmatched' then 1 else 0 end) as unmatched")->get()->keyBy('stream_id');
        $used = RateLimiter::attempts('ingest:'.$project);

        return view('diagnostics', compact('app','streams','stats','counts','used'));
    }
}
