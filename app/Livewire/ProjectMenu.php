<?php

namespace App\Livewire;

use Livewire\Attributes\On;
use Livewire\Component;

class ProjectMenu extends Component
{
    #[On('projects-changed')]
    public function refreshProjects(): void {}

    public function render()
    {
        return view('livewire.project-menu');
    }
}
