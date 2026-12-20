<?php

namespace App\Livewire;

use App\Alerts;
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

    public function render()
    {
        $application = Alerts::projects(auth()->user())->find($this->project) ?? abort(403);
        $streams = DB::table('streams')->where('project_id', $this->project)->where('deleting', false)
            ->orderBy('id')->get(['id', 'name', 'ingest_mode', 'agents_only', 'key_expires_at', DB::raw('digest is not null as active')])->keyBy('id');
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
            $waiting = $waiting || (!$item->agents_only && $item->active && $last <= $this->baseline[$id]);
        }

        return view('livewire.integration', compact('application', 'source', 'streams', 'selected', 'receipts', 'waiting') + SenderExamples::build($selected,$this->stream));
    }
}
