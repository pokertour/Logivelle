<?php

namespace App\Livewire;

use App\Alerts;
use App\Reports;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use Livewire\Component;

final class ReportDesk extends Component
{
    use ToastErrors;

    #[Url]
    public int $application = 0;

    #[Url]
    public string $cadence = 'weekly';

    #[Url]
    public bool $compare = true;

    #[Url]
    public string $date = '';

    public ?int $channel = null;

    public int $hour = 8;

    private function channels()
    {
        return DB::table('subscriptions')->where('user_id', auth()->id())->whereIn('project_id',
            Alerts::projects(auth()->user())->where('deleting', false)->select('id'));
    }

    public function updatedApplication(): void
    {
        $this->reset('channel');
    }

    public function schedule(): void
    {
        $this->validate(['channel' => 'required|integer', 'hour' => 'required|integer|min:0|max:23', 'cadence' => 'required|in:daily,weekly,monthly']);
        abort_unless($this->channels()->where('project_id', $this->application)->find($this->channel), 403);
        DB::table('report_schedules')->upsert([[
            'subscription_id' => $this->channel, 'cadence' => $this->cadence, 'hour' => $this->hour,
            'compare' => $this->compare, 'next_at' => Reports::next($this->cadence, $this->hour),
        ]], ['subscription_id', 'cadence'], ['hour', 'compare', 'next_at']);
        $this->dispatch('toast', message: __('Saved'));
    }

    public function remove(int $id): void
    {
        abort_unless(DB::table('report_schedules')->whereIn('subscription_id', $this->channels()->select('id'))->where('id', $id)->delete(), 404);
        $this->dispatch('toast', message: __('Removed'));
    }

    public function render()
    {
        abort_unless(isset(Reports::PERIODS[$this->cadence]) && validator(['date' => $this->date], ['date' => 'nullable|date_format:Y-m-d|after:1970-01-01|before_or_equal:today'])->passes(), 422);
        $projects = Alerts::projects(auth()->user())->where('deleting', false)->orderBy('name')->pluck('name', 'id');
        $report = Reports::build(auth()->user(), $this->application, $this->cadence, $this->compare, $this->date ?: null);
        $channels = $this->channels()->where('project_id', $this->application)->get(['id', 'channel']);
        $scheduled = DB::table('report_schedules as r')->join('subscriptions as s', 's.id', 'r.subscription_id')
            ->whereIn('s.id', $this->channels()->select('id'))->orderBy('r.next_at')->get(['r.*', 's.project_id', 's.channel']);
        $query = ['application' => $this->application, 'cadence' => $this->cadence, 'compare' => (int) $this->compare, 'date' => $report['until']];

        return view('livewire.report-desk',compact('projects','report','channels','scheduled','query'));
    }
}
