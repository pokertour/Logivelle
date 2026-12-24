<?php

namespace App\Livewire;

use App\Alerts;
use App\Insights as Analysis;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Insights extends Component
{
    #[Locked]
    public int $project;

    public function render()
    {
        $user = auth()->user();
        $app = Alerts::projects($user)->where('deleting', false)->find($this->project);
        abort_unless($app, 403);

        return view('livewire.insights', [
            'app' => $app,
            'report' => Analysis::report($user, $this->project),
            'links' => Analysis::correlations($user, $this->project),
        ]);
    }
}
