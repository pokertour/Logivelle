<div class="content space-y-5">
    <div class="line flex-wrap gap-3">
        <h1><flux:icon.chart-bar class="cue green"/>{{ __('Reports') }}</h1>
        <div class="flex gap-2">
            @foreach(['html','pdf'] as $format)
            <form method="get" action="/reports/export/{{ $format }}">
                @foreach($query as $key=>$value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
                <button class="btn" type="submit"><flux:icon.arrow-down-tray class="size-4"/>{{ strtoupper($format) }}</button>
            </form>
            @endforeach
        </div>
    </div>
    <div class="card space-y-4">
        <div class="flex flex-wrap gap-3 items-center">
            <select class="ctrl grow min-w-0" wire:model.live="application" aria-label="{{ __('Application') }}"><option value="0">{{ __('All applications') }}</option>
                @foreach($projects as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
            </select>
            <select class="ctrl" wire:model.live="cadence" aria-label="{{ __('Period') }}">
                @foreach(\App\Reports::PERIODS as $key=>$name)<option value="{{ $key }}">{{ __($name) }}</option>@endforeach
            </select>
            <label class="flex items-center gap-2"><input type="checkbox" wire:model.live="compare">{{ __('Compare with previous period') }}</label>
        </div>
        <div class="line flex-wrap gap-2">
            <div class="flex items-center gap-2">
                <button class="btn" wire:click="$set('date','{{ $report['from'] }}')" aria-label="{{ __('Previous period') }}">←</button>
                <b class="font-mono text-xs">{{ $report['from'] }} – {{ \Carbon\CarbonImmutable::parse($report['until'])->subDay()->toDateString() }} UTC</b>
                @php($next=\Carbon\CarbonImmutable::parse($report['until'])->addUnit(['daily'=>'day','weekly'=>'week','monthly'=>'month'][$cadence]))
                <button class="btn" @disabled($next->isFuture()) wire:click="$set('date','{{ $next->toDateString() }}')" aria-label="{{ __('Next period') }}">→</button>
            </div>
            @if($compare)<span class="muted text-xs">{{ __('Previous period') }} · {{ $report['previous_from'] }} – {{ \Carbon\CarbonImmutable::parse($report['from'])->subDay()->toDateString() }}</span>@endif
        </div>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
        @foreach($report['current'] as $metric=>$total)
        <div class="card space-y-2">
            <h2><flux:icon.chart-bar class="cue {{ ['events'=>'blue','errors'=>'red','incidents'=>'green'][$metric] }}"/>{{ __(ucfirst($metric)) }}</h2>
            <div class="line flex-wrap"><b class="font-mono text-2xl">{{ number_format($total,0,'.',' ') }}</b>
            @if($compare)
                @php($change=$total-$report['previous'][$metric])
                <span class="font-mono text-sm {{ $metric==='events'||!$change?'muted':($change>0?'text-amber-500':'text-teal-500') }}">{{ sprintf('%+d',$change) }}</span>
            @endif</div>
            @if($compare)<small class="muted">{{ __('Previous') }} · {{ $report['previous'][$metric] }}</small>@endif
        </div>
        @endforeach
    </div>
    <section class="card space-y-4">
        <h2><flux:icon.squares-2x2 class="cue blue"/>{{ $application ? __('Streams') : __('Applications') }} · {{ __('Ranked by errors') }}</h2>
        @forelse($report['sources'] as $row)
            <div class="space-y-2">
                <div class="line flex-wrap"><b class="break-all">{{ $row->name }}</b><span class="muted text-xs">{{ __('Events') }} {{ $row->events }} · {{ __('Errors') }} {{ $row->errors }} · {{ __('Incidents') }} {{ $row->incidents }}</span></div>
                <div class="h-1 rounded-full bg-current/10"><div class="h-full rounded-full bg-amber-500" style="width:{{ round(100*$row->errors/max(1,$report['sources']->first()->errors),2) }}%"></div></div>
            </div>
        @empty<p class="muted">{{ __('No retained events in this period.') }}</p>@endforelse
    </section>
    <div class="grid gap-3 md:grid-cols-2">
        @foreach(['top_errors'=>'Top errors','top_incidents'=>'Top incidents'] as $key=>$title)
        <section class="card space-y-3 min-w-0">
            <h2><flux:icon.exclamation-triangle class="cue {{ $loop->first?'red':'blue' }}"/>{{ __($title) }}</h2>
            @forelse($report[$key] as $row)
                <x-link class="line gap-2 hover:underline" href="/{{ $row->project_id }}?incident={{ $row->issue_id }}">
                    <span class="truncate">#{{ $row->issue_id }} · {{ $row->application }} / {{ $row->stream }}</span>
                    <b class="font-mono shrink-0">× {{ $row->hits }}</b>
                </x-link>
            @empty<span class="muted">—</span>@endforelse
        </section>
        @endforeach
    </div>
    <p class="muted">{{ __('Based on retained events and current incident thresholds.') }}</p>
    <section class="card space-y-4">
        <h2><flux:icon.clock class="cue green"/>{{ __('Scheduled reports') }} · UTC</h2>
        @if(!$application)
            <p class="muted">{{ __('Select one application above to schedule a report.') }}</p>
        @elseif($channels->isEmpty())
            <x-link class="btn" href="/notifications">{{ __('Notification channels') }} →</x-link>
        @else
            <p class="muted">{{ __('Send the last complete period. Weekly on Monday, monthly on the first day. Saving replaces the same channel and frequency.') }}</p>
            <form class="flex flex-wrap gap-3 items-end" wire:submit="schedule">
                <label>{{ __('Channel') }}<select class="ctrl" wire:model="channel" required><option value="">—</option>
                    @foreach($channels as $sub)<option value="{{ $sub->id }}">{{ explode(':',$sub->channel)[0] }} · #{{ $sub->id }}</option>@endforeach
                </select></label>
                <label>{{ __('Hour') }}<select class="ctrl" wire:model="hour">@foreach(range(0,23) as $h)<option value="{{ $h }}">{{ sprintf('%02d:00',$h) }}</option>@endforeach</select></label>
                <button class="btn primary">{{ __('Schedule') }} · {{ __(\App\Reports::PERIODS[$cadence]) }}</button>
            </form>
        @endif
        @foreach($scheduled as $job)
        <div class="line flex-wrap gap-2" wire:key="report-{{ $job->id }}">
            <b>{{ $projects[$job->project_id] }} · {{ __(\App\Reports::PERIODS[$job->cadence]) }}</b>
            <span class="muted">{{ explode(':',$job->channel)[0] }} #{{ $job->subscription_id }} · {{ $job->next_at }} {{ $job->compare ? '· Δ' : '' }}</span>
            <x-confirm :message="__('Remove scheduled report?')" action="$wire.remove({{ $job->id }})">{{ __('Remove') }}</x-confirm>
        </div>
        @endforeach
    </section>
</div>
