<div class="preferences space-y-4" x-data="{client:'curl'}">
@php
$clients = \App\SenderExamples::CLIENTS;
$read = fn($file) => file_get_contents(base_path('integrations/'.$file));
@endphp
<div class="line flex-wrap"><h1>{{ $application->name }} / {{ $source->name }}</h1>
<div class="flex flex-wrap gap-2">
<x-link class="btn" :href="'/'.$project.'/agents'">Logivelle Agent</x-link>
<x-link class="btn" :href="'/'.$project.'/settings'">{{ __('Streams and settings') }}</x-link></div></div>
<div class="tabs flex-wrap">
@foreach($clients as $id=>$name)
<button type="button" @click="client='{{ $id }}'" :class="{active: client==='{{ $id }}'}" :aria-pressed="client==='{{ $id }}'">{{ $name }}</button>
@endforeach
</div>
<section class="card space-y-4">
<h2>01 · {{ __('Configure the sender') }}</h2>
<p>{{ __('Select the streams used by this sender. Each key belongs to one stream. The first stream handles untagged Laravel warnings.') }}</p>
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
<b>{{ $item->name }}</b><code>{{ $multi?'LOGIVELLE_KEY_'.strtoupper($aliases[$item->id]):'LOGIVELLE_KEY' }}</code>
@if(!$item->active)<span class="text-amber-600">{{ __('Ask an administrator to create a key for this stream first.') }}</span>@endif
</div>
@endforeach
<p class="muted">{{ __('Use the stream key on the server only. Use HTTPS in production and keep secrets out of messages.') }}</p>
<div x-show="client==='laravel'" x-cloak>
<x-snippet label=".env" :code="$env"/>
</div>
<div x-show="client!=='laravel'">
<x-snippet label="Bash" :code="$bash"/>
</div>
</section>
<details class="card space-y-3 prompt-card">
<summary>{{ __('Prompt for an AI coding agent') }}</summary>
@foreach($clients as $id=>$client)
<div x-show="client==='{{ $id }}'"><x-snippet :label="$client" :code="$prompts[$id]"/></div>
@endforeach
</details>
<section wire:key="sdk-{{ (int)$multi }}" class="card space-y-4" x-show="client!=='curl' || @js($multi)" x-cloak>
@if($multi)<div x-show="client==='curl'"><x-snippet label="route.sh" :code="$read('route.sh')"/></div>@endif
<h2>02 · {{ __('Add the integration') }}</h2>
<div x-show="client==='laravel'" class="space-y-3">
<p>{{ __('Forward warnings and higher with PHP cURL. Add these entries to the services array and the provider boot method, then reload configuration.') }}</p>
<x-snippet label="config/services.php" :code="$config"/>
<p>{{ __('Set logivelle_stream in the log context to route an event explicitly, including info events. Unknown aliases are skipped.') }}</p>
<x-snippet label="app/Providers/AppServiceProvider.php · boot()" :code="$read('laravel.boot')"/>
</div>
<div x-show="['php','laravel'].includes(client)">
<x-snippet label="Logivelle.php · PHP 8 + cURL" :code="$read('Logivelle.php')"/>
<p class="muted" x-show="client==='laravel'">app/Support/Logivelle.php</p>
</div>
<div x-show="client==='node'"><x-snippet label="logivelle.mjs · Node.js 20+" :code="$read('logivelle.mjs')"/></div>
<div x-show="client==='python'"><x-snippet label="logivelle.py · Python 3" :code="$read('logivelle.py')"/></div>
</section>
<section class="card space-y-4">
<h2 wire:key="step-{{ (int)$multi }}"><span x-text="client==='curl' && !@js($multi)?'02':'03'"></span> · {{ __('Send a test event') }}</h2>
@foreach($tests as $id=>$code)
<div x-show="client==='{{ $id }}'" x-cloak>
<x-snippet :label="$clients[$id]" :code="$code"/>
</div>
@endforeach
<p class="muted">{{ __('Run the command on the sending server, then check the timestamp below.') }}</p>
<div class="space-y-3" @if($waiting) wire:poll.visible.5s @endif>
@foreach($selected as $item)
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
<p>{{ __('Check the server URL and proxy. For HTTP 401, verify the stream key. If lost, rotate it in settings and update your senders.') }}</p>
</details>
</section>
</div>
