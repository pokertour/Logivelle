<div class="content space-y-5">
    @php($s = $report['signals'])
    <div class="line flex-wrap gap-3">
        <h1><flux:icon.chart-bar class="cue green"/>{{ $app->name }} / {{ __('Log insights') }}</h1>
        <button class="btn" wire:click="$refresh" wire:loading.attr="disabled"><flux:icon.arrow-path class="size-4"/>{{ __('Refresh') }}</button>
    </div>
    <p class="muted">{{ __('Last 10 minutes') }} · {{ $report['utc'] }} UTC</p>
    <div class="grid gap-3 md:grid-cols-3">
        <section class="card space-y-2">
            <h2><flux:icon.chart-bar class="cue blue"/>{{ __('Events') }}</h2>
            <strong class="text-2xl font-mono">{{ $s['volume'] }}</strong>
            <p class="muted">{{ __('Previous hour average per 10 min') }} · {{ $s['average'] ?? __('Insufficient history') }}</p>
            @if($s['change'])<strong class="text-amber-500">{{ __($s['change']) }}</strong>@endif
        </section>
        <section class="card space-y-2">
            <h2><flux:icon.exclamation-triangle class="cue text-red-400"/>{{ __('Errors') }}</h2>
            <strong class="text-2xl font-mono">{{ $report['errors'] }}</strong>
            <p class="muted">{{ __('Error and above') }}</p>
        </section>
        <section class="card space-y-2">
            <h2><flux:icon.shield-check class="cue green"/>{{ __('Possible login failures') }}</h2>
            <strong class="text-2xl font-mono">{{ $s['failures'] }}</strong>
            <p class="muted">{{ __('Distinct indexed IPs') }} · {{ $s['ips'] }}</p>
            @if($s['suspicious'])<strong class="text-amber-500">{{ __('Repeated authentication failures') }}</strong>@endif
            @if($s['sample'])<x-link class="btn" href="/{{ $project }}?sample={{ $s['sample'] }}">{{ __('Event') }} #{{ $s['sample'] }} <flux:icon.arrow-up-right class="inline-block size-3.5 shrink-0 align-middle" aria-hidden="true"/></x-link>@endif
        </section>
    </div>
    <details class="muted"><summary>{{ __('How detection works') }}</summary><p class="mt-2">{{ __('Volume alerts require history and either 3× the average with at least 30 events, or a 75% drop from an average of at least 30. Ten HTTP 401 responses or matching login failure messages trigger a warning. These are signals, not proof of an attack.') }}</p></details>
    <section class="card space-y-3">
        <h2><flux:icon.squares-2x2 class="cue blue"/>{{ __('Error patterns') }}</h2>
        <p class="muted">{{ __('Similar messages are grouped by stream and environment. First seen refers only to retained events.') }}</p>
        @if($report['limited'])<small>{{ __('Showing the 50 most frequent fingerprints.') }}</small>@endif
        @forelse($report['groups'] as $group)
            @php($first = $group['examples'][0])
            <details class="pattern-row" wire:key="pattern-{{ $first->issue_id }}">
                <summary>
                    <span class="font-mono text-sm">×{{ $group['hits'] }}</span>
                    <span class="min-w-0 break-words">{{ $first->message }}<small class="block muted">{{ $first->stream }} / {{ $first->environment }} · {{ __('Variants') }} {{ $group['variants'] }}</small></span>
                    <span class="muted">{{ $group['first_retained'] ? __('First seen') : __('Recurring') }} ▾</span>
                </summary>
                @foreach($group['examples'] as $example)
                    <div class="line gap-2 py-2 flex-wrap"><span class="break-all">×{{ $example->hits }} · {{ $example->first_retained ? __('First seen') : __('Recurring') }} · {{ $example->message }}</span>
                        <x-link class="btn" href="/{{ $project }}?sample={{ $example->sample }}">{{ __('Event') }} #{{ $example->sample }} <flux:icon.arrow-up-right class="inline-block size-3.5 shrink-0 align-middle" aria-hidden="true"/></x-link>
                    </div>
                @endforeach
            </details>
        @empty<p class="muted">{{ __('No errors in this window.') }}</p>@endforelse
    </section>
    <section class="card space-y-3">
        <h2><flux:icon.rocket-launch class="cue green"/>{{ __('Deployment comparison') }}</h2>
        <p class="muted">{{ __('Error counts before and after each deployment, with equal windows up to 30 minutes. Last five deployments in seven days.') }}</p>
        @forelse($report['deployments'] as $d)
            <div class="line pattern-row flex-wrap gap-2">
                <div class="break-all"><strong>{{ $d->release_name }}</strong> · {{ $d->stream }} / {{ $d->environment }}<small class="block muted">{{ $d->created_at }} UTC · ±{{ $d->seconds }} s</small></div>
                <span class="font-mono">{{ $d->before }} → <strong @class(['text-amber-500'=>$d->after>$d->before])>{{ $d->after }}</strong></span>
            </div>
        @empty<p class="muted">{{ __('No recent deployments.') }}</p>@endforelse
    </section>
    <section class="card space-y-3">
        <h2><flux:icon.link class="cue blue"/>{{ __('Shared request IDs') }}</h2>
        <p class="muted">{{ __('Matching IDs across accessible streams suggest a possible link. Check the events to confirm.') }}</p>
        @forelse($links as $link)
            <div class="pattern-row space-y-2">
                <code class="break-all">{{ $link['request_id'] }}</code>
                <div class="flex flex-wrap gap-2">
                @foreach($link['sources'] as $source)
                    <x-link class="btn break-all" href="/{{ $source->application_id }}?sample={{ $source->sample }}">{{ $source->application }} / {{ $source->stream }} · ×{{ $source->hits }} <flux:icon.arrow-up-right class="inline-block size-3.5 shrink-0 align-middle" aria-hidden="true"/></x-link>
                @endforeach
                </div>
            </div>
        @empty<p class="muted">{{ __('No shared request IDs found.') }}</p>@endforelse
    </section>
</div>
