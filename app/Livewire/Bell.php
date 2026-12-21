<?php

namespace App\Livewire;

use App\Notices;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\On;
use Livewire\Component;

class Bell extends Component
{
    #[On('inbox-updated')]
    public function refreshCount(): void {}

    public function render()
    {
        return view('livewire.bell', ['count' => Notices::mine()->whereNull('read_at')->count() + (auth()->user()->admin ? DB::table('agent_alerts')->where('user_id', auth()->id())->whereNull('read_at')->count() + DB::table('discovery_alerts')->where('user_id',auth()->id())->whereNull('read_at')->count() : 0)]);
    }
}
