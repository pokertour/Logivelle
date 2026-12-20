@php
    $data=json_decode($selected->payload,true);
    $native = $selected->parse_state === 'native';
    $rawLine = $native ? null : ($data['context']['_raw'] ?? null);
    if (!$native) unset($data['context']['_raw']);
    $payload = json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
@endphp
@php($position=array_search($selected->id,$visibleIds,true))
<dialog class="log-drawer" wire:key="log-inspector" wire:ignore.self x-data="{}"
    x-init="$nextTick(() => { if ($el.isConnected && !$el.open) $el.showModal() })"
    @cancel.prevent="$wire.$set('detail',null)" @click.self="$wire.$set('detail',null)"
    aria-labelledby="inspected-event">
<div class="log-drawer-inner">
<header class="line gap-2">
    <strong id="inspected-event">{{ __('Event') }} #{{ $selected->id }}</strong>
    <div class="flex gap-2">
        @foreach([-1=>'Previous log',1=>'Next log'] as $delta=>$label)
            @php($target=$position===false ? null : ($visibleIds[$position+$delta]??null))
            <button type="button" class="btn" aria-label="{{ __($label) }}" title="{{ __($label) }}" @disabled(!$target) wire:click="$set('detail',{{ $target??'null' }})">{{ $delta===-1?'↑':'↓' }}</button>
        @endforeach
        <button type="button" class="btn" autofocus aria-label="{{ __('Back to results') }}" wire:click="$set('detail',null)"><flux:icon.x-mark class="size-4"/></button>
    </div>
</header>
<section class="space-y-4" wire:key="selected-{{ $selected->id }}" x-init="$el.closest('dialog').scrollTop=0">
<time class="muted">{{ $selected->received }} UTC</time>
<div class="flex items-center flex-wrap gap-3"><span class="badge {{ $selected->level }}">{{ $selected->level }}</span><h2>{{ $selected->message }}</h2></div>
@if($selected->request_id)<x-link class="btn w-fit" :href="'/'.$selected->project_id.'/ops/tail?q='.rawurlencode('request_id:'.$selected->request_id)">{{ __('Related events') }} · {{ $selected->request_id }} →</x-link>@endif
@if($access==='admin' && $current)
<x-link class="btn" :href="'/'.$current->id.'/pipeline?source='.$selected->stream_id.'&example='.$selected->id.'#studio'">{{ __('Test this log in the parser') }}</x-link>
@endif
<p class="muted">{{ $selected->project }} / {{ $selected->stream }} · {{ $selected->environment }}</p>
@if($selected->severity >= $selected->incident_rank)
@include('console.incident')
@endif
@if(!empty($data['exception']))
<h2>{{ __('Exception trace') }}</h2>
<pre><b>{{ $data['exception']['class']??'Exception' }}</b>
{{ $data['exception']['file']??'' }}{{ isset($data['exception']['line'])?':'.$data['exception']['line']:'' }}
@foreach((array)($data['exception']['trace']??[]) as $frame)
<span class="text-violet-300">#{{ $loop->index }}</span>  {{ is_string($frame)?$frame:json_encode($frame,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) }}
@endforeach</pre>
@endif

<div x-data="{raw:false}" class="space-y-3">
    <div class="tabs">
        <button type="button" :class="{active:!raw}" :aria-pressed="!raw" @click="raw=false">{{ __('Parsed') }}</button>
        <button type="button" :class="{active:raw}" :aria-pressed="raw" @click="raw=true">{{ __('Raw') }}</button>
    </div>
    <div x-show="!raw"><x-snippet :label="__('JSON payload')" :code="$payload"/></div>
    <div x-show="raw" x-cloak>
        @if($native && isset($data['message']))
            <p class="muted">{{ __('Native JSON event. No parser was applied.') }}</p>
            <x-snippet :label="__('Stored JSON')" :code="$payload"/>
        @elseif(is_string($rawLine))
            <x-snippet :label="__('Source before parsing · masking applied')" :code="$rawLine" preserve/>
        @else
            <p class="muted">{{ __('Original text unavailable. For custom parsers enable raw retention for future logs.') }}</p>
        @endif
    </div>
</div>
</section>

</div>
<x-toast local/>
</dialog>
