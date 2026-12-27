<?php

namespace App\Livewire;

use App\Alerts;
use App\Intelligence as Analysis;
use App\EventStudy;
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

    #[Url]
    public ?int $compare = null;

    #[Url]
    public string $pins = '';

    public function pin(int $id): void
    {
        $study = EventStudy::inspect(auth()->user(), $this->project, $id, null, $this->pins) ?? abort(403);
        $ids = $study['folder']->keys();
        $this->pins = ($ids->contains($id) ? $ids->reject(fn ($v) => $v == $id) : $ids->push($id))->take(10)->implode(',');
    }

    public function render()
    {
        $user = auth()->user();
        $app = Alerts::projects($user)->where('deleting', false)->find($this->project) ?? abort(403);
        $report = Analysis::anomalies($user, $this->project);
        $timeline = $this->event ? Analysis::timeline($user, $this->project, $this->event, $this->nearby, exact: $this->exact) : null;

        $study = $timeline ? EventStudy::inspect($user, $this->project, $this->event, $this->compare, $this->pins) : null;

        return view('livewire.intelligence', compact('app', 'report', 'timeline', 'study'));
    }
}
