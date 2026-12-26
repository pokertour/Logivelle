<?php

namespace App\Livewire;

use App\Alerts;
use App\LogWindow;
use App\Operations;
use Livewire\Attributes\Locked;
use Livewire\Component;

class LogContext extends Component
{
    #[Locked]
    public int $project;

    #[Locked]
    public int $event;

    public bool $expanded = false;

    public bool $all = false;

    public int $size = 5;

    public function render()
    {
        $window = null;
        if ($this->expanded) {
            abort_unless(Alerts::projects(auth()->user())->where('deleting', false)->find($this->project), 403);
            $anchor = Operations::events($this->project)->where('s.deleting', false)->where('e.id', $this->event)->first(['e.id', 'e.received', 'i.stream_id']);
            if ($anchor) {
                $window = LogWindow::around($this->project, $anchor, min(25, max(1, $this->size)), $this->all);
            }
        }

        return view('livewire.log-context', compact('window'));
    }
}
