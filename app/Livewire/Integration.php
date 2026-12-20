<?php

namespace App\Livewire;

use App\Alerts;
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
    public ?int $baseline = null;

    public function render()
    {
        $application = Alerts::projects(auth()->user())->find($this->project) ?? abort(403);
        $source = DB::table('streams')->where('project_id', $this->project)
            ->find($this->stream, ['name', 'key_expires_at', DB::raw('digest is not null as active')]) ?? abort(404);
        $source->active = $source->active && (! $source->key_expires_at || $source->key_expires_at > now()->toDateTimeString());
        $received = DB::table('events')->join('issues', 'events.issue_id', '=', 'issues.id')
            ->where('issues.stream_id', $this->stream)
            ->where('events.message', 'Logivelle connection test')->orderByDesc('events.id')
            ->first(['events.id', 'events.received']);
        $this->baseline ??= $received->id ?? 0;

        return view('livewire.integration', compact('application', 'source', 'received'));
    }
}
