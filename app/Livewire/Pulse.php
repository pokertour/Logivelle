<?php

namespace App\Livewire;

use App\Alerts;
use App\Models\User;
use App\Operations;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Pulse extends Component
{
    #[Locked]
    public int $project;

    public bool $paused = false;

    public static function snapshot(User $user, int $project): array
    {
        $app = Alerts::projects($user)->where('deleting', false)->find($project) ?? abort(403);
        $now = now()->toImmutable();
        $streams = DB::table('streams')->where('project_id', $project)->where('deleting', false);
        $online = DB::table('agent_routes as r')->join('agents as a', 'a.id', 'r.agent_id')
            ->whereIn('r.stream_id', $streams->select('id'))->where('a.seen', '>=', $now->subSeconds(90))->distinct()->count('a.id');
        $rows = Operations::events($project)->where('s.deleting', false)
            ->where('e.received', '>', $now->subMinute())->where('e.received', '<=', $now)
            ->selectRaw("s.name, count(*) as hits, sum(case when e.level in ('error','critical','alert','emergency') then 1 else 0 end) as errors, sum(case when e.level='warning' then 1 else 0 end) as warnings, count(distinct case when i.severity >= ? then i.id end) as incidents", [$app->incident_rank])
            ->groupBy('s.id', 's.name')->orderByDesc('hits')->orderBy('s.id')->get();

        return ['name' => $app->name, 'utc' => $now->toDateTimeString(), 'online' => $online,
            'events' => $rows->sum('hits'), 'incidents' => $rows->sum('incidents'), 'errors' => $rows->sum('errors'),
            'active' => $rows->count(), 'streams' => $rows->take(12)];
    }

    public function render()
    {
        return view('livewire.pulse', self::snapshot(auth()->user(), $this->project));
    }
}
