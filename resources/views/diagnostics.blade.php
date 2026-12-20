<x-frame><x-shell>
<x-slot:title>{{ $app->name }}</x-slot:title>
<div class="content space-y-5">
@if($app->paused)<p class="card p-4">{{ __('Ingestion paused') }}</p>@endif
<div class="line flex-wrap gap-3"><h1>{{ __('Ingestion diagnostics') }}</h1><x-link href="/{{ $app->id }}/diagnostics" class="btn">{{ __('Refresh') }} · {{ now()->format('H:i:s') }} UTC</x-link></div>
<p>{{ __('Quota usage per minute') }} · <b>{{ $used }} / {{ $app->quota }}</b></p>
@if($app->archive_failure)<p>{{ __('Archive failed. Local payloads retained.') }} · {{ $app->archive_failure }}</p>@endif
<p class="muted">{{ __('Requests blocked before Laravel are invisible here. Check your reverse proxy.') }}</p>
@forelse($streams as $stream)
@php($row=$stats->get($stream->id))
<section class="card p-5 space-y-4">
<div class="line flex-wrap gap-2"><h2>{{ $stream->name }}</h2>
<x-link class="btn" href="/{{ $app->id }}/integrations/{{ $stream->id }}">{{ __('Integrations') }}</x-link></div>
<div class="vitals">
@foreach(['Last received · UTC'=>$row?->recent??'—','Heartbeat · UTC'=>$stream->heartbeat??'—','Key expiry · UTC'=>!$stream->enabled?__('Disabled'):($stream->key_expires_at?($stream->key_expires_at<=now()->toDateTimeString()?__('Expired').' · ':'').$stream->key_expires_at:__('Never')),'Compressed / retained'=>($row?->packed??0).' / '.($row?->total??0),'Unmatched logs'=>$row?->unmatched??0] as $label=>$value)
<div><small>{{ __($label) }}</small><strong>{{ $value }}</strong></div>
@endforeach
</div>
<b>{{ __('API requests · 24 h') }}</b>
<x-http-counts :counts="$counts->get($stream->id,collect())->pluck('hits','status')"/>
</section>
@empty<x-link class="btn" href="/{{ $app->id }}/settings">{{ __('Settings') }}</x-link>@endforelse
<details class="card p-5"><summary class="cursor-pointer">{{ __('Run a sender check') }}</summary>
<p class="my-4">{{ __('Save as diagnose.py and run python3 diagnose.py with LOGIVELLE_URL set. Add --send to submit a test event.') }}</p>
<x-snippet label="diagnose.py" :code="file_get_contents(base_path('integrations/diagnose.py'))"/>
</details>
</div>
</x-shell></x-frame>
