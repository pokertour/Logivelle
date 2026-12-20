<?php

namespace App\Livewire;

use App\Notices;
use Livewire\Component;
use Livewire\WithPagination;

class Inbox extends Component
{
    use WithPagination;

    public bool $unread = false;

    public function updatedUnread()
    {
        $this->resetPage();
    }

    public function read(?int $id = null)
    {
        Notices::mine()->whereNull('read_at')->when($id !== null, fn ($q) => $q->where('id', $id))->update(['read_at' => now()]);
        $this->resetPage();
        $this->dispatch('inbox-updated');
        $this->dispatch('toast', message: __('Marked as read'));
    }

    public function render()
    {
        $items = Notices::mine()->join('projects', 'projects.id', 'notices.project_id')->when($this->unread, fn ($q) => $q->whereNull('read_at'))->orderByDesc('notices.id')->simplePaginate(20, ['notices.*', 'projects.name']);

        return view('livewire.inbox', compact('items'));
    }
}
