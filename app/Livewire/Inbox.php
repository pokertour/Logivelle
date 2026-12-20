<?php

namespace App\Livewire;

use App\Notices;
use Illuminate\Support\Facades\DB;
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
        if ($id === null && auth()->user()->admin) {
            DB::table('agent_alerts')->where('user_id', auth()->id())->delete();
        }
        $this->resetPage();
        $this->dispatch('inbox-updated');
        $this->dispatch('toast', message: __('Marked as read'));
    }

    public function render()
    {
        $items = Notices::mine()->join('projects', 'projects.id', 'notices.project_id')->when($this->unread, fn ($q) => $q->whereNull('read_at'))->orderByDesc('notices.id')->simplePaginate(20, ['notices.*', 'projects.name']);

        $jobs = auth()->user()->admin ? DB::table('agent_alerts as n')->join('agent_jobs as j', 'j.id', 'n.job_id')->join('agents as a', 'a.id', 'j.agent_id')->where('n.user_id', auth()->id())->latest('n.id')->limit(20)->get(['a.name', 'j.kind', 'j.state', 'j.updated_at']) : [];

        return view('livewire.inbox', compact('items', 'jobs'));
    }
}
