<?php

namespace App\Livewire;

use App\Alerts;
use App\Security;
use App\SenderExamples;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Integration extends Component
{
    #[Locked]
    public int $project;

    #[Locked]
    public int $stream;

    #[Locked]
    public array $baseline = [];

    public array $additional = [];

    private function canManage(): bool
    {
        return auth()->user()->admin || \App\Access::members()->where([
            'user_id' => auth()->id(), 'project_id' => $this->project, 'role' => 'admin',
        ])->exists();
    }

    public function firstKey(): void
    {
        abort_unless($this->canManage(), 403);
        $key = 'lv_'.bin2hex(random_bytes(32));
        $days = Security::policy()->key_days;
        $created = DB::table('streams')->where([
            'project_id' => $this->project, 'id' => $this->stream, 'deleting' => false, 'agents_only' => false,
        ])->whereNull('digest')->update([
            'digest' => hash('sha256', $key),
            'key_expires_at' => $days ? now()->addDays($days) : null,
        ]);
        if ($created) {
            Security::record('key.rotated', 'stream:'.$this->stream);
            $this->dispatch('key-created', token: $key);
        }
    }

    public function render()
    {
        $application = Alerts::projects(auth()->user())->find($this->project) ?? abort(403);
        $streams = DB::table('streams')->where('project_id', $this->project)->where('deleting', false)
            ->orderBy('id')->get(['id', 'name', 'ingest_mode', 'api_only', 'agents_only', 'key_expires_at', DB::raw('digest is not null as active')])->keyBy('id');
        $source = $streams->get($this->stream) ?? abort(404);
        $selected = $streams->only([$this->stream, ...array_filter($this->additional, 'is_numeric')]);
        $latest = DB::table('events')->join('issues', 'events.issue_id', '=', 'issues.id')
            ->whereIn('issues.stream_id', $selected->keys())->where('events.message', 'Logivelle connection test')
            ->groupBy('issues.stream_id')->selectRaw('issues.stream_id, max(events.id) as last_id');
        $receipts = DB::table('events')->joinSub($latest, 'last', 'events.id', '=', 'last.last_id')
            ->get(['events.id', 'events.received', 'last.stream_id'])->keyBy('stream_id');
        $waiting = false;
        foreach ($selected as $id => $item) {
            $item->active = $item->active && (! $item->key_expires_at || $item->key_expires_at > now()->toDateTimeString());
            $last = $receipts->get($id)?->id ?? 0;
            $this->baseline[$id] ??= $last;
            $waiting = $waiting || (! $item->agents_only && $item->active && $last <= $this->baseline[$id]);
        }

        $canManage = $this->canManage();

        return view('livewire.integration', compact('canManage', 'application', 'source', 'streams', 'selected', 'receipts', 'waiting') + SenderExamples::build($selected, $this->stream));
    }
}
