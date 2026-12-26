<?php

namespace App\Livewire;

use App\Alerts;
use App\Intelligence as Analysis;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

final class Intelligence extends Component
{
    #[Locked]
    public int $project;

    #[Url]
    public ?int $event = null;

    public bool $nearby = false;

    #[Url]
    public bool $exact = false;

    public function render()
    {
        $user = auth()->user();
        $app = Alerts::projects($user)->where('deleting', false)->find($this->project) ?? abort(403);
        $report = Analysis::anomalies($user, $this->project);
        $timeline = $this->event ? Analysis::timeline($user, $this->project, $this->event, $this->nearby, exact: $this->exact) : null;

        return view('livewire.intelligence', compact('app', 'report', 'timeline'));
    }
}
