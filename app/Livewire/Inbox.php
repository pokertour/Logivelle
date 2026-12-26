<?php

namespace App\Livewire;

use App\Alerts;
use App\Notices;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Component;
use Livewire\WithPagination;

class Inbox extends Component
{
    use ToastErrors;
    use WithPagination;

    public bool $showHistory = false;

    public function quiet(string $start, string $end): void
    {
        if ($start !== '' || $end !== '') {
            validator(compact('start', 'end'), [
                'start' => 'required|date_format:H:i', 'end' => 'required|date_format:H:i|different:start',
            ])->validate();
        }
        auth()->user()->forceFill(['quiet_start' => $start ?: null, 'quiet_end' => $end ?: null])->save();
        $this->dispatch('toast', message: __('Saved'));
    }

    private function attempts()
    {
        return DB::table('alert_history as h')->join('subscriptions as s', 's.id', 'h.subscription_id')
            ->where('s.user_id', auth()->id())->whereIn('s.project_id', Alerts::projects(auth()->user())->where('deleting', false)->select('id'))
            ->where('h.created_at', '>=', now()->subDays(30));
    }

    public function retry(int $id): void
    {
        $row = $this->attempts()->where('h.id', $id)->where('h.result', 'Failed')->where('h.agent', false)->first(['h.*', 's.project_id']) ?? abort(404);
        $sub = DB::table('subscriptions')->where('user_id', auth()->id())->find($row->subscription_id) ?? abort(404);
        $stream = null;
        if ($row->monitor_id) {
            $stream = DB::table('monitors as m')->join('streams as s', 'm.stream_id', 's.id')
                ->where('m.id', $row->monitor_id)->where('s.project_id', $row->project_id)->where('s.deleting', false)->value('s.id');
            abort_unless($stream && $sub->monitor_alerts, 403);
        }
        if (Alerts::paused($row->project_id, $stream)) {
            $this->dispatch('toast', message: __('Maintenance'), type: 'error');

            return;
        }
        if (! RateLimiter::attempt('retry-alert:'.auth()->id(), 5, fn () => true, 60)) {
            $this->dispatch('toast', message: __('Try again in a minute.'), type: 'error');

            return;
        }
        if (! DB::table('alert_history')->where('id', $id)->where('result', 'Failed')->update(['result' => 'Retried'])) {
            return;
        }
        $ok = Alerts::send($sub, (bool) $row->test, $row->label, $row->monitor, false, $row->total, $row->monitor_id, $row->report_key);
        $this->dispatch('toast', message: $ok ? __('Sent') : __('Not sent. Check delivery history.'), type: $ok ? 'success' : 'error');
    }

    public bool $unread = false;

    public string $scope = '';

    public function clearFilters(): void
    {
        $this->reset('scope', 'unread');
        $this->resetPage();
    }

    public function updatedUnread(): void
    {
        $this->resetPage();
    }

    public function updatedScope(): void
    {
        $this->resetPage();
    }

    private function notices()
    {
        return Notices::mine()->when($this->scope !== '', fn ($q) => $q->where('notices.project_id', (int) $this->scope));
    }

    private function jobs()
    {
        return DB::table('agent_alerts')->where('agent_alerts.user_id', auth()->id());
    }

    private function discoveries()
    {
        return DB::table('discovery_alerts')->where('discovery_alerts.user_id', auth()->id());
    }

    private function includeJobs(): bool
    {
        return auth()->user()->admin && in_array($this->scope, ['', 'agents'], true);
    }

    public function read(?int $id = null, bool $agent = false, bool $read = true, bool $discovery = false): void
    {
        abort_if($id === null && ! $read, 422);
        $changes = ['read_at' => $read ? now() : null];
        if (! $agent && ! $discovery) {
            $this->notices()->when($id !== null, fn ($q) => $q->where('id', $id), fn ($q) => $q->whereNull('read_at'))->update($changes);
        }
        if ($this->includeJobs() && ($discovery || $id === null)) {
            $this->discoveries()->when($id !== null, fn ($q) => $q->where('id', $id), fn ($q) => $q->whereNull('read_at'))->update($changes);
        }
        if ($this->includeJobs() && ((! $discovery && $agent) || $id === null)) {
            $this->jobs()->when($id !== null, fn ($q) => $q->where('id', $id), fn ($q) => $q->whereNull('read_at'))->update($changes);
        }
        if ($id === null && $this->unread) {
            $this->resetPage();
        }
        $this->dispatch('inbox-updated');
        $this->dispatch('toast', message: $read ? __('Marked as read') : __('Marked as unread'));
    }

    public function render()
    {
        $projects = Alerts::projects(auth()->user())->orderBy('name')->pluck('name', 'id');
        $feed = $this->notices()->join('projects as p', 'p.id', 'notices.project_id')
            ->leftJoin('issues as i', 'i.id', 'notices.issue_id')
            ->selectRaw("notices.id, notices.project_id, notices.issue_id, notices.kind, notices.created_at, notices.read_at, p.name, coalesce(notices.monitor,i.summary) as description, 'notice' as source");
        if ($this->includeJobs()) {
            $feed->unionAll($this->discoveries()->join('agents as a', 'a.id', 'discovery_alerts.agent_id')
                ->selectRaw("discovery_alerts.id, null, null, 'New Docker containers', discovery_alerts.created_at, discovery_alerts.read_at, a.name, discovery_alerts.summary, 'discovery'"));
            $feed->unionAll($this->jobs()->join('agent_jobs as j', 'j.id', 'agent_alerts.job_id')->join('agents as a', 'a.id', 'j.agent_id')
                ->selectRaw("agent_alerts.id, null, null, j.kind, j.updated_at, agent_alerts.read_at, a.name, j.state, 'agent'"));
        }
        $query = DB::query()->fromSub($feed, 'feed');
        $count = (clone $query)->whereNull('read_at')->count();
        $items = $query->when($this->unread, fn ($q) => $q->whereNull('read_at'))
            ->orderByDesc('created_at')->orderBy('source')->orderByDesc('id')->paginate(20);
        if ($items->currentPage() > $items->lastPage()) {
            $this->setPage($items->lastPage());
            $items = $query->paginate(20);
        }

        $denied = auth()->user()->admin && $this->scope === '' && DB::table('security_events')
            ->where('action', 'like', 'ingestion.%')->where('created_at', '>=', now()->subHour())->exists();

        $attempts = $this->showHistory ? $this->attempts()->latest('h.id')->limit(50)->get(['h.*', 's.channel', 's.project_id']) : [];

        return view('livewire.inbox', compact('attempts','items', 'count', 'projects', 'denied'));
    }
}
