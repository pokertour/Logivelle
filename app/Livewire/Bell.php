<?php

namespace App\Livewire;

use App\Notices;
use Livewire\Attributes\On;
use Livewire\Component;

class Bell extends Component
{
    #[On('inbox-updated')]
    public function refreshCount(): void {}

    public function render()
    {
        return view('livewire.bell', ['count' => Notices::mine()->whereNull('read_at')->count()]);
    }
}
