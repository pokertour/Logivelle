<?php

namespace App\Livewire;

use App\Alerts;
use App\Investigation as Analysis;
use App\Security;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Investigation extends Component
{
    #[Locked]
    public int $project;

    public string $ip = '';

    public string $account = '';

    public int $hours = 24;

    public string $signal = '';

    public string $kind = 'ip';

    public string $indicator = '';

    public int $limit = 25;

    private function manage(): bool
    {
        return auth()->user()->admin || \App\Access::members()->where(['user_id' => auth()->id(), 'project_id' => $this->project, 'role' => 'admin'])->exists();
    }

    private function application()
    {
        return Alerts::projects(auth()->user())->where('deleting', false)->find($this->project) ?? abort(403);
    }

    public function add(): void
    {
        $this->application();
        abort_unless($this->manage(), 403);
        $value = Analysis::normalize($this->kind, $this->indicator);
        if (! $value) {
            $this->addError('indicator', __('Enter a valid IP, country code or ASN.'));

            return;
        }
        DB::table('security_watch')->insertOrIgnore(['project_id' => $this->project, 'kind' => $this->kind, 'indicator' => $value]);
        Security::record('watch.added', 'project:'.$this->project);
        $this->reset('indicator');
        $this->resetErrorBag();
        $this->dispatch('toast', message: __('Saved'));
    }

    public function remove(int $id): void
    {
        $this->application();
        abort_unless($this->manage(), 403);
        abort_unless(DB::table('security_watch')->where('project_id', $this->project)->where('id', $id)->delete(), 404);
        Security::record('watch.removed', 'project:'.$this->project);
        $this->dispatch('toast', message: __('Saved'));
    }

    public function clear(): void
    {
        $this->reset('ip', 'account', 'signal', 'hours', 'limit');
    }

    public function render()
    {
        $app = $this->application();
        abort_unless(in_array($this->hours, [1, 6, 24, 168], true), 422);
        $result = Analysis::report($this->project, trim($this->ip), trim($this->account), $this->hours);
        $rows = collect($result['rows'])->filter(fn ($row) => ! $this->signal || isset($row['signals'][$this->signal]));
        $watch = DB::table('security_watch')->where('project_id', $this->project)->orderBy('kind')->get();

        return view('livewire.investigation', compact('app', 'rows', 'result', 'watch') + ['manage' => $this->manage()]);
    }
}
