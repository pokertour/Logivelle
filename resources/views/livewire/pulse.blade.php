<div class="content space-y-5 pulse-page" @unless($paused) wire:poll.visible.5s @endunless>
    <div class="line flex-wrap gap-3">
        <h1><flux:icon.bolt class="cue green"/>Logivelle Pulse</h1>
        <div class="flex gap-2">
            <button class="btn" wire:click="$toggle('paused')">{{ $paused?__('Resume'):__('Pause') }}</button>
            <button class="btn" @click="window.lvScreen($el.closest('.pulse-page'))" aria-label="{{ __('Full screen') }}"><flux:icon.arrows-pointing-out class="size-4"/></button>
        </div>
    </div>
    <p class="muted">{{ $name }} · {{ $utc }} UTC · {{ __('Last 60 seconds') }} · {{ $paused?__('Paused'):'5 s' }}</p>
    <div class="pulse-board card {{ $paused?'still':'' }}">
        <div class="pulse-input">
            <h3>{{ __('Active streams') }} · {{ $active }}</h3>
            @forelse($streams as $source)
                <div class="pulse-row" wire:key="flow-{{ md5($source->name) }}" style="--speed:{{ max(.65,4-log10(1+$source->hits)) }}s">
                    <b class="truncate" title="{{ $source->name }}">{{ $source->name }}</b>
                    <span>{{ $source->hits }}</span>
                    <i class="{{ $source->errors?'fail':($source->warnings?'warn':'') }}"></i>
                </div>
            @empty
                <p class="muted">{{ __('No events') }}</p>
            @endforelse
            @if($active>12)<small>+ {{ $active-12 }}</small>@endif
        </div>
        <div class="pulse-core"><img src="/logivelle.png" alt="" width="58"><strong>{{ number_format($events/60,2) }}</strong><small>{{ __('Events') }} / s</small></div>
        <div class="pulse-output">
            @foreach([__('Agents online')=>$online,__('Incidents')=>$incidents,__('Errors')=>$errors] as $label=>$value)
                <div><small>{{ $label }}</small><strong>{{ $value }}</strong></div>
            @endforeach
        </div>
    </div>
    <p class="muted">{{ __('Each line shows the highest severity in the last minute. Speed reflects volume.') }}</p>
    <x-link class="btn w-fit" :href="'/'.$project.'/ops/tail'">{{ __('Live') }} →</x-link>
</div>
