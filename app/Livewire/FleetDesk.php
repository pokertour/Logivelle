<?php

namespace App\Livewire;

use App\AgentSettings;
use App\Fleet;
use App\Instance;
use App\Security;
use App\Waves;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

final class FleetDesk extends Component
{
    public int $host = 0;

    public string $group = '';

    public int $wave = 1;

    public ?int $start = null;

    public int $hours = 1;

    public int $period = 24;

    private function check(): void
    {
        abort_unless(auth()->user()?->admin, 403);
    }

    private function agent()
    {
        $this->check();

        return DB::table('agents')->find($this->host) ?? abort(404);
    }

    public function mount(): void
    {
        $this->check();
        $this->host = (int) DB::table('agents')->orderBy('name')->value('id');
        if ($this->host) {
            $this->updatedHost();
        }
    }

    public function updatedHost(): void
    {
        $a = $this->agent();
        $this->group = $a->cohort ?? '';
        $this->wave = $a->wave;
        $this->start = $a->window_start;
        $this->hours = $a->window_hours;
        $this->resetErrorBag();
    }

    public function save(): void
    {
        $this->check();
        $this->validate(['group' => ['nullable', 'string', 'max:48', 'regex:/^[A-Za-z0-9_-]+$/D'], 'wave' => 'required|integer|between:1,20', 'start' => 'nullable|integer|between:0,23', 'hours' => 'required|integer|between:1,23']);
        $a = $this->agent();
        DB::table('agents')->where('id', $a->id)->update(['cohort' => $this->group !== '' ? strtolower($this->group) : null, 'wave' => $this->wave, 'window_start' => $this->start, 'window_hours' => $this->hours]);
        Security::record('fleet.window', 'agent:'.$a->id);
        $this->updatedHost();
        $this->dispatch('toast', message: __('Saved'));
    }

    public function deploy(string $target, string $group): void
    {
        $this->check();
        $release = Instance::get('agent_release');
        abort_unless($group !== '' && $this->agent()->cohort === $group && ($release['version'] ?? null) === $target && Fleet::hasProof($release), 422);
        $count = DB::transaction(function () use ($group, $release) {
            $queued = 0;
            foreach (DB::table('agents')->where('cohort', $group)->orderBy('id')->lockForUpdate()->get() as $a) {
                if (Fleet::queue($a, $release, true)) {
                    Security::record('fleet.deploy', 'agent:'.$a->id);
                    $queued++;
                }
            }

            return $queued;
        });
        $this->dispatch('toast', message: __('Updates queued: :count', ['count' => $count]));
    }

    public function probe(int $route): void
    {
        $agent = $this->agent();
        abort_unless(DB::table('agent_routes')->where('agent_id', $agent->id)->where('enabled', true)->where('id', $route)->increment('probe'), 404);
        Security::record('fleet.probe', 'route:'.$route);
        $this->dispatch('toast', message: __('Diagnostic requested'));
    }

    public function render()
    {
        $this->check();
        abort_unless(in_array($this->period, [6, 24, 168], true), 422);
        $hosts = DB::table('agents')->orderBy('name')->get(['id', 'name', 'cohort', 'wave', 'version', 'seen', 'window_start', 'window_hours']);
        $a = $this->host ? $this->agent() : null;
        $release = Instance::get('agent_release');
        $target = Fleet::hasProof($release) ? ($release['version'] ?? null) : null;
        $members = ($a?->cohort ?? '') !== '' ? $hosts->where('cohort', $a->cohort)->sortBy('wave') : collect();
        $samples = Waves::history($this->host, $this->period);
        $bins = $samples->groupBy(fn ($row) => min(59, intdiv(now()->timestamp - strtotime($row->sampled.' UTC'), $this->period * 60)))->map(fn ($group) => $group->max(fn ($p) => round(100 * $p->used / $p->capacity, 1)));
        $routes = DB::table('agent_routes')->where('agent_id', $this->host)->orderBy('source')->get(['id', 'source', 'health', 'probe', 'enabled']);
        $versions = $a ? AgentSettings::current($a) : [];

        return view('livewire.fleet-desk', compact('a','hosts','bins','members','routes','versions','target','samples'));
    }
}
