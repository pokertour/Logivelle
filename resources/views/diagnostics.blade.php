<div data-panel class="content">
@php
    $requests = $counts->flatten(1);
    $failures = $requests->where('status','>=',400)->sum('hits');
    $success = $requests->whereBetween('status',[200,299])->sum('hits');
    $now = now();
@endphp
<div class="telemetry">
    <div class="line">
        <h1><flux:icon.signal class="cue green"/>{{ $app->name }} / {{ __('Ingestion diagnostics') }}</h1>
        <button type="button" class="btn" wire:click="$refresh" wire:loading.attr="disabled"><flux:icon.arrow-path class="size-4" wire:loading.class="animate-spin"/>{{ __('Refresh') }} · {{ $now->format('H:i:s') }} UTC</button>
    </div>
    @if($app->paused)<p class="data-sheet sheet-note caution">{{ __('Ingestion paused') }}</p>@endif
    @if($app->archive_failure)<p class="data-sheet sheet-note caution">{{ __('Archive failed. Local payloads retained.') }} · {{ $app->archive_failure }}</p>@endif
    <dl class="reading-grid">
        <div><dt><flux:icon.signal/>{{ __('API requests · 24 h') }}</dt><dd>{{ number_format($requests->sum('hits'),0,'.',app()->isLocale('fr') ? ' ' : ',') }}</dd></div>
        <div><dt><flux:icon.check-circle/>{{ __('Accepted') }} · 24 h</dt><dd class="positive">{{ number_format($success,0,'.',app()->isLocale('fr') ? ' ' : ',') }}</dd></div>
        <div><dt><flux:icon.exclamation-triangle/>{{ __('HTTP errors') }} · 24 h</dt><dd @class(['caution'=>$failures])>{{ number_format($failures,0,'.',app()->isLocale('fr') ? ' ' : ',') }}</dd></div>
        <div><dt><flux:icon.clock/>{{ __('Quota usage per minute') }}</dt><dd @class(['caution'=>$used >= $app->quota])>{{ number_format($used,0,'.',app()->isLocale('fr') ? ' ' : ',') }} <small>/ {{ number_format($app->quota,0,'.',app()->isLocale('fr') ? ' ' : ',') }}</small></dd></div>
    </dl>
    <section class="data-sheet">
        <div class="sheet-heading"><h2><flux:icon.signal class="cue green"/>{{ __('Streams') }} · {{ $streams->count() }}</h2><span class="muted">{{ __('API requests · 24 h') }}</span></div>
        @forelse($streams as $stream)
        @php
            $row = $stats->get($stream->id);
            $codes = $counts->get($stream->id,collect())->pluck('hits','status')->sortKeysDesc();
            $expired = $stream->enabled && $stream->key_expires_at && $stream->key_expires_at <= $now->toDateTimeString();
        @endphp
        <article class="stream-report" wire:key="report-{{ $stream->id }}">
            <div class="report-top">
                <h2>{{ $stream->name }}</h2>
                <x-http-counts :counts="$codes"/>
                <x-link class="btn" href="/{{ $app->id }}/integrations/{{ $stream->id }}">{{ __('Integrations') }} <flux:icon.arrow-right class="size-4"/></x-link>
            </div>
            <dl class="report-fields">
                <div><dt>{{ __('Last received · UTC') }}</dt><dd>{{ $row?->recent ?? '—' }}</dd></div>
                <div><dt>{{ __('Heartbeat · UTC') }}</dt><dd>{{ $stream->heartbeat ?? '—' }}</dd></div>
                <div><dt>{{ __('Key expiry · UTC') }}</dt><dd @class(['caution'=>$expired])>{{ !$stream->enabled ? __('Disabled') : ($stream->key_expires_at ? ($expired ? __('Expired').' · ' : '').$stream->key_expires_at : __('Never')) }}</dd></div>
                <div><dt>{{ __('Compressed / retained') }}</dt><dd>{{ $row?->packed ?? 0 }} / {{ $row?->total ?? 0 }}</dd></div>
                <div><dt>{{ __('Unmatched logs') }}</dt><dd @class(['caution'=>$row?->unmatched])>{{ $row?->unmatched ?? 0 }}</dd></div>
            </dl>
        </article>
        @empty
        <div class="sheet-heading"><p class="muted">{{ __('Add a stream in application settings first.') }}</p><x-link class="btn" href="/{{ $app->id }}/settings">{{ __('Settings') }}</x-link></div>
        @endforelse
        <p class="sheet-note">{{ __('Requests blocked before Laravel are invisible here. Check your reverse proxy.') }}</p>
    </section>
<details wire:ignore.self class="card p-5"><summary class="cursor-pointer">{{ __('Run a sender check') }}</summary>
<p class="my-4">{{ __('Run python3 diagnose.py with LOGIVELLE_URL set. Use --send only for standard direct streams. For signed tests open Integrations.') }}</p>
<x-snippet label="diagnose.py" :code="file_get_contents(base_path('integrations/diagnose.py'))"/>
</details>
</div>
</div>
