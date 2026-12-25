<div class="preferences space-y-4" x-data="{client:'curl',token:''}" @key-created="token=$event.detail.token">
@php
$clients = \App\SenderExamples::CLIENTS;
$read = function($file) use ($protected,$default,$multi) {
    if (!$protected) return file_get_contents(base_path('integrations/'.$file));
    if ($file==='laravel.boot') return str_replace('app()->environment()', 'app()->environment(), $stream', file_get_contents(base_path('integrations/laravel.boot')));
    return str_replace('__DEFAULT__',$multi ? '__missing__' : $default,file_get_contents(base_path('integrations/signed/'.$file)));
};
$modes = ['standard'=>'Bearer','signed'=>'Ed25519','strict'=>'Ed25519 + mTLS','hybrid'=>'Ed25519 + ML-DSA-65','hybrid_strict'=>'Ed25519 + ML-DSA-65 + mTLS'];
$direct = $selected->where('agents_only',false);
$showScript = $multi || $protected;

@endphp
<div class="line flex-wrap"><h1><flux:icon.puzzle-piece class="cue green"/>{{ $application->name }} / {{ $source->name }}</h1>
<div class="flex flex-wrap gap-2">
@if(!$source->api_only)<x-link class="btn" :href="'/'.$project.'/agents'">Logivelle Agent</x-link>@endif
<x-link class="btn" :href="'/'.$project.'/settings'">{{ __('Streams and settings') }}</x-link></div></div>
@if($direct->isNotEmpty())
<details class="card space-y-3" wire:ignore.self>
<summary>OpenTelemetry · OTLP/HTTP JSON</summary>
<p>{{ __('Send up to 50 log records per request. Use JSON with compression disabled. Each stream has its own exporter.') }}</p>
@foreach($direct as $otel)
    @php $alias=$aliases[$otel->id]; @endphp
    @if($otel->ingest_mode==='standard')
        @php
        $var=$multi?'LOGIVELLE_KEY_'.strtoupper($alias):'LOGIVELLE_KEY';
        $yaml="exporters:\notlphttp/$alias:\n  logs_endpoint: ".json_encode(rtrim(config('app.url'),'/').'/api/otlp/v1/logs',JSON_UNESCAPED_SLASHES)."\n  encoding: json\n  compression: none\n  headers:\n    Authorization: Bearer ".'${env:'.$var.'}';
        $yaml=str_replace("\n","\n  ",$yaml);
        @endphp
        <x-snippet :label="$otel->name" :code="$yaml"/>
    @else
        <p>{{ $otel->name }} · {{ __('Use a signing gateway for this stream. Standard collectors cannot sign Logivelle requests.') }}</p>
    @endif
@endforeach
<x-snippet :label="__('AI prompt')" :code="__('Configure OTLP HTTP JSON logs using these exporters. Route each service to exactly one stream. Limit batches to 50 records and 512 KiB. Preserve secret references, authentication and local logs.')"/>
</details>
<div class="tabs flex-wrap">
@foreach($clients as $id=>$name)
<button type="button" @click="client='{{ $id }}'" :class="{active: client==='{{ $id }}'}" :aria-pressed="client==='{{ $id }}'">{{ $name }}</button>
@endforeach
</div>
@endif
<section class="card space-y-4">
<h2>01 · {{ __('Configure the sender') }}</h2>
<p>{{ __('Select the streams used by this sender. Each direct stream needs its own key.') }}</p>
<div class="flex flex-wrap gap-2">
@foreach($streams->sortBy(fn($item)=>$item->id===$stream?0:1) as $item)
<label class="btn" wire:key="route-{{ $item->id }}">
<input type="checkbox" @if($item->id===$stream) checked disabled @else wire:model.live="additional" value="{{ $item->id }}" @endif>
{{ $item->name }}
</label>
@endforeach
</div>
@foreach($selected as $item)
<div class="line flex-wrap gap-2">
<b>{{ $item->name }}</b><span class="muted">{{ $modes[$item->ingest_mode] }}</span>
@if($item->agents_only)
<x-link class="btn" :href="'/'.$project.'/agents'">{{ __('Managed agents only') }} →</x-link>
@else
<code>{{ $multi?'LOGIVELLE_KEY_'.strtoupper($aliases[$item->id]):'LOGIVELLE_KEY' }}</code>
@if(!$item->active && $canManage && $item->id === $stream && !$item->key_expires_at)
<button class="btn primary" wire:click="firstKey" wire:loading.attr="disabled">{{ __('Create key') }}</button>
@elseif(!$item->active)<span class="text-amber-600">{{ __('Ask an administrator to create a key for this stream first.') }}</span>@endif
@endif
</div>
@endforeach
<div x-cloak x-show="token" class="space-y-2">
<p>{{ __('Copy this key now. It will not be shown again.') }}</p>
<pre tabindex="0" x-text="token"></pre>
<button class="btn" @click="navigator.clipboard.writeText(token).then(()=>$dispatch('toast',{message:@js(__('Copied'))}))" x-show="!!navigator.clipboard">{{ __('Copy') }}</button>
<button class="btn" @click="token=''">{{ __('Hide') }}</button>
</div>
@if($selected->contains('agents_only',true))
<p>{{ __('Agent-only streams are excluded from direct examples. Map their sources in Agents.') }}</p>
<x-snippet :label="__('Prompt for an AI coding agent')" :code="__('Use Logivelle Agent for agent-only streams. Configure local sources and request routing from the instance administrator. Never send directly. Use hybrid enrollment for hybrid streams and configure the client certificate for strict modes.')"/>
@endif
@if($direct->isNotEmpty())
@if($protected)
<p>{{ __('Use Bash, cURL and OpenSSL 3.5+ on the sending server. Set LOGIVELLE_URL to the HTTPS origin. Save send.sh beside the adapter, in app/Support for Laravel.') }}</p>
@foreach($direct as $sender)
@if($sender->ingest_mode !== 'standard')<p class="muted">{{ $sender->name }} · <code>/etc/logivelle/senders/{{ $sender->id }}/</code></p>@endif
@endforeach
<details class="space-y-3"><summary>{{ __('Prepare signing keys') }}</summary>
<p>{{ __('Reuse existing private keys. For new keys run once as the sender with write access to /etc/logivelle/senders. Register only the printed public keys in stream order, Ed25519 first. For mTLS install client.crt and client.key in the same directory.') }}</p>
<x-snippet label="Bash" :code="$generation"/>
<x-link class="btn" :href="'/'.$project.'/settings?edit='.$direct->first()->id">{{ __('Ingestion security') }}</x-link>
</details>
@endif
<p class="muted">{{ __('Use the stream key on the server only. Use HTTPS in production and keep secrets out of messages.') }}</p>
<div x-show="client==='laravel'" x-cloak>
<x-snippet label=".env" :code="$env"/>
</div>
<div x-show="client!=='laravel'">
<x-snippet label="Bash" :code="$bash"/>
</div>
@endif
</section>
@if($direct->isNotEmpty())
<details class="card space-y-3 prompt-card">
<summary>{{ __('Prompt for an AI coding agent') }}</summary>
@foreach($clients as $id=>$client)
<div x-show="client==='{{ $id }}'"><x-snippet :label="$client" :code="$prompts[$id]"/></div>
@endforeach
</details>
<section wire:key="sdk-{{ (int)$multi }}-{{ (int)$protected }}" class="card space-y-4" x-show="client!=='curl' || @js($showScript)" x-cloak>
@if($multi && !$protected)<div x-show="client==='curl'"><x-snippet label="route.sh" :code="$read('route.sh')"/></div>@endif
<h2>02 · {{ __('Add the integration') }}</h2>
@if($protected)<x-snippet label="send.sh" :code="$script"/>@endif
<div x-show="client==='laravel'" class="space-y-3">
<p>{{ $default ? __('Untagged warnings go to :alias.', ['alias'=>$default]) : __('The primary stream is agent-only. Skip untagged events.') }}</p>
<p>{{ __('Add these entries to the services array and the provider boot method, then reload configuration and restart workers.') }}</p>
<x-snippet label="config/services.php" :code="$config"/>
<p>{{ __('Set logivelle_stream in the log context to route an event explicitly, including info events. Unknown aliases are skipped.') }}</p>
<x-snippet label="app/Providers/AppServiceProvider.php · boot()" :code="$read('laravel.boot')"/>
</div>
<div x-show="['php','laravel'].includes(client)">
<x-snippet label="Logivelle.php · PHP 8" :code="$read('Logivelle.php')"/>
<p class="muted" x-show="client==='laravel'">app/Support/Logivelle.php</p>
</div>
<div x-show="client==='node'"><x-snippet label="logivelle.mjs · Node.js 20+" :code="$read('logivelle.mjs')"/></div>
<div x-show="client==='python'"><x-snippet label="logivelle.py · Python 3" :code="$read('logivelle.py')"/></div>
</section>
<section class="card space-y-4">
<h2 wire:key="step-{{ (int)$showScript }}"><span x-text="client==='curl' && !@js($showScript)?'02':'03'"></span> · {{ __('Send a test event') }}</h2>
@foreach($tests as $id=>$code)
<div x-show="client==='{{ $id }}'" x-cloak>
<x-snippet :label="$clients[$id]" :code="$code"/>
</div>
@endforeach
<p class="muted">{{ __('Run the command on the sending server, then check the timestamp below.') }}</p>
<div class="space-y-3" @if($waiting) wire:poll.visible.5s @endif>
@foreach($direct as $item)
@php($received=$receipts->get($item->id))
<div class="line flex-wrap gap-2" wire:key="receipt-{{ $item->id }}">
<div role="status"><b>{{ $item->name }} · {{ __('Last test received') }}</b>
<p class="{{ $received?'text-emerald-500':'muted' }}">{{ $received ? $received->received.' UTC' : __('No test received yet') }}</p>
@if(($received?->id ?? 0) > $baseline[$item->id])
<strong class="text-emerald-500">{{ __('New test received') }}</strong>
@elseif($item->active)
<p class="muted">{{ __('Waiting for a new test on this stream…') }}</p>
@endif
</div>
@if($received)
<x-link class="btn" :href="'/'.$project.'?detail='.$received->id">{{ __('View log') }}</x-link>
@endif
</div>
@endforeach
<button class="btn primary" wire:click="$refresh" wire:loading.attr="disabled">{{ __('Check again') }}</button>
</div>
<details><summary>{{ __('No log yet?') }}</summary>
@if($protected)
<p>{{ __('Check the clock, keys and certificate. Allow 8 KiB per header for hybrid requests. Regenerate the examples after any policy change.') }}</p>
@else
<p>{{ __('Check the server URL and proxy. For HTTP 401, verify the stream key. If lost, rotate it in settings and update your senders.') }}</p>
@endif
</details>
</section>
@endif
</div>
