<div class="content space-y-5" x-data="{}">
    <div class="line flex-wrap gap-3">
        <h1><flux:icon.bolt class="cue green"/>{{ $app->name }} / {{ __('Intelligence') }}</h1>
        <button class="btn" wire:click="$refresh" wire:loading.attr="disabled"><flux:icon.arrow-path class="size-4"/>{{ __('Refresh') }}</button>
    </div>
    <div class="flex flex-wrap gap-4 items-center muted">
        <span>{{ __('Last 10 minutes') }} · {{ $report['utc'] }} UTC</span>
        <span>{{ __('Events') }} <b>{{ $report['volume'] }}</b></span>
        <span>{{ __('Daily median') }} <b>{{ $report['daily_median'] ?? '—' }}</b> · {{ $report['daily_slots'] }}/7 {{ __('days') }}</span>
        <span>{{ __('Errors') }} <b>{{ $report['errors'] }}</b></span>
    </div>
    <div class="grid gap-4 xl:grid-cols-5 items-start">
        <section class="card space-y-4 xl:col-span-2 min-w-0">
            <h2><flux:icon.chart-bar class="cue blue"/>{{ __('Anomalies') }} · {{ count($report['signals']) }}</h2>
            <p class="muted">{{ __('Priority out of 100 · observed events vs baseline') }}</p>
            @foreach($report['signals'] as $signal)
                <button class="intel-signal" @click="if (innerWidth < 1280) $refs.timeline.scrollIntoView()" wire:click="$set('event',{{ $signal['event'] }})">
                    <span class="font-mono {{ $signal['score']>=75?'text-amber-500':'green' }}">{{ $signal['score'] }}</span>
                    <span class="min-w-0 wrap-anywhere"><strong>{{ __($signal['kind']) }}</strong>
                    <small class="block muted">{{ $signal['label']!==''?$signal['label'].' · ':'' }}#{{ $signal['event'] }}</small></span>
                    <span class="font-mono">{{ $signal['value'] }} / {{ $signal['baseline'] }}</span>
                </button>
            @endforeach
            @if(!$report['ready'])<p class="muted">{{ __('Collect at least 30 events across the preceding hour to build the hourly baseline.') }}</p>
            @elseif(!$report['signals'])<p>{{ __('No anomalies detected in this window.') }}</p>@endif
            @if($report['limited'])<p class="text-amber-500">{{ __('Up to 30 signals. New values are checked only for complete windows of up to 2,000 events.') }}</p>@endif
            <details>
                <summary>{{ __('How to read these signals') }}</summary>
                <p class="muted mt-2">{{ __('Counts use the previous hour per ten minutes. New values were absent in that hour. Weekly activity compares the same UTC slot one and two weeks ago. Priority is a review order, not a probability.') }}</p>
                <p class="muted mt-2">{{ __('Daily spikes require triple the median of at least five active days in the same UTC slot, with a median of 10 or more. Repeated errors require five occurrences of one issue and triple the prior hourly rate.') }}</p>
                @if(!$report['weekly_ready'])<p class="muted mt-2">{{ __('Weekly history is insufficient.') }}</p>@endif
            </details>
        </section>
        <section x-ref="timeline" class="card space-y-4 xl:col-span-3 min-w-0 scroll-mt-20">
            <h2><flux:icon.clock class="cue green"/>{{ __('Event timeline') }}</h2>
            <form wire:submit="$refresh" class="flex flex-wrap gap-2">
                <input class="ctrl min-w-0 grow" type="number" min="1" required placeholder="{{ __('Event ID') }}" aria-label="{{ __('Event ID') }}" wire:model="event">
                <button class="btn primary">{{ __('Trace') }}</button>
                @if($event)<button class="btn" type="button" wire:click="$set('event',null)">{{ __('Recent events') }}</button>@endif
            </form>
            @if($event)
                <div class="flex flex-wrap gap-3">
                <label class="inline-flex gap-2 items-center"><input type="checkbox" wire:model.live="exact">{{ __('Matching IDs only') }}</label>
                @unless($exact)<label class="inline-flex gap-2 items-center"><input type="checkbox" wire:model.live="nearby">{{ __('Include nearby events (±2 s)') }}</label>@endunless
                </div>
                <p class="muted">{{ __('Same environment · request, trace or correlation ID ±5 min. Account and IP matches ±30 s are optional clues.') }}</p>
                @if(!$timeline)<p>{{ __('Event unavailable') }}</p>
                @else
                    <div class="flex flex-wrap gap-3 items-center">
                        <span class="state resolved">{{ __('Linked applications') }} · {{ $timeline['linked_applications'] }}</span>
                        <span class="muted">{{ __('Receipt span') }} · {{ $timeline['span_seconds'] }} s</span>
                    </div>
                    @if($timeline['first_error_id'])<p class="muted">{{ __('The first visible error on this path is a starting point for investigation. Receipt order cannot prove causality.') }}</p>@endif
                    @if($timeline['limited'])<p>{{ __('Only the first 100 matches are shown.') }}</p>@endif
                    @if($study)
                        @include('livewire.study', $study)
                    @endif
                    @foreach($timeline['events'] as $item)
                        <article class="intel-step {{ $item['id']===$event?'intel-selected':'' }}">
                            <div class="flex gap-2 flex-wrap items-center">
                                <time class="font-mono muted">{{ substr($item['utc'],11,8) }} UTC</time>
                                <small class="font-mono muted">{{ sprintf('%+d', $item['delta']) }} s</small>
                                @if($item['id']===$timeline['first_error_id'])<strong class="text-amber-500">{{ __('First linked error') }}</strong>@endif
                                <span class="green">{{ __($item['reason']) }}</span>
                                <x-link class="ml-auto underline" href="/{{ $item['project'] }}?sample={{ $item['id'] }}">#{{ $item['id'] }}</x-link>
                            </div>
                            <strong>{{ $item['application'] }} / {{ $item['stream'] }}</strong>
                            <p><span class="intel-level {{ $item['level'] }}">{{ $item['level'] }}</span> {{ $item['message'] }}</p>
                        </article>
                    @endforeach
                @endif
            @else
                <p class="muted">{{ __('Choose an anomaly or recent event to trace its path across applications.') }}</p>
                @foreach($report['recent'] as $row)
                    <button class="intel-signal" wire:click="$set('event',{{ $row['id'] }})"><span class="font-mono">#{{ $row['id'] }}</span><span class="wrap-anywhere">{{ $row['stream'] }} · {{ $row['level'] }}</span><time class="muted">{{ substr($row['utc'],11,8) }}</time></button>
                @endforeach
            @endif
        </section>
    </div>
</div>
