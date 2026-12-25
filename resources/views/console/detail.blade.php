@php
    $data=json_decode($selected->payload,true);
    $native = $selected->parse_state === 'native';
    $rawLine = $native ? null : ($data['context']['_raw'] ?? null);
    if (!$native) unset($data['context']['_raw']);
    $indexed = [];
    foreach ($this::COLUMNS as $key=>$column) {
        if (isset($selected->$column)) $indexed[$key]=(string)$selected->$column;
    }
    $summary = $indexed + array_filter([
        'ip'=>data_get($data,'context.ip'), 'user'=>data_get($data,'context.attempted_email'),
        'category'=>data_get($data,'context.reason'), 'method'=>data_get($data,'tags.method'),
        'route'=>data_get($data,'tags.route'), 'geo.country'=>data_get($data,'geo.country'), 'geo.asn'=>data_get($data,'geo.asn')
    ],'is_scalar');
    $fields = \Illuminate\Support\Arr::dot((array)$data);
    $payload = json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    if ($native && $selected->original_level && isset($data['message'])) $data['level']=$selected->original_level;
    $original=json_encode(\Illuminate\Support\Arr::except((array)$data,'geo'),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
@endphp
@php $position=array_search($selected->id,$visibleIds,true); @endphp
<dialog class="log-drawer" wire:key="log-inspector" wire:ignore.self x-data="{}"
    x-init="$nextTick(() => { if ($el.isConnected && !$el.open) $el.showModal() })"
    @cancel.prevent="$wire.$set('detail',null)" @click.self="$wire.$set('detail',null)"
    aria-labelledby="inspected-event">
<div class="log-drawer-inner">
<header class="line gap-2">
    <strong id="inspected-event">{{ __('Event') }} #{{ $selected->id }}</strong>
    <div class="flex gap-2">
        @foreach([-1=>'Previous log',1=>'Next log'] as $delta=>$label)
            @php $target=$position===false ? null : ($visibleIds[$position+$delta]??null); @endphp
            <button type="button" class="btn" aria-label="{{ __($label) }}" title="{{ __($label) }}" @disabled(!$target) wire:click="$set('detail',{{ $target??'null' }})">{{ $delta===-1?'↑':'↓' }}</button>
        @endforeach
        <button type="button" class="btn" autofocus aria-label="{{ __('Back to results') }}" wire:click="$set('detail',null)"><flux:icon.x-mark class="size-4"/></button>
    </div>
</header>
<section class="space-y-4" wire:key="selected-{{ $selected->id }}" x-init="$el.closest('dialog').scrollTop=0">
@if($selected->source_auth ?? null)
<details class="muted break-all"><summary>{{ __('Ingestion security') }} · {{ ['bearer'=>'Bearer','signed'=>'Ed25519','mtls'=>'Ed25519 + mTLS','hybrid'=>'Ed25519 + ML-DSA-65','hybrid_mtls'=>'Ed25519 + ML-DSA-65 + mTLS'][$selected->source_auth] }}</summary>
<p>IP · {{ $selected->source_ip }} @if($selected->source_agent) · Agent #{{ $selected->source_agent }} @endif</p>
@if($selected->source_key)<code>Ed25519 SHA-256 · {{ $selected->source_key }}</code>@endif
@if($selected->source_pq)<br><code>ML-DSA-65 SHA-256 · {{ $selected->source_pq }}</code>@endif</details>
@endif
<time class="muted">{{ $selected->received }} UTC</time>
<div class="flex items-center flex-wrap gap-3"><span class="badge {{ $selected->level }}">{{ $selected->level }}</span><h2>{{ $selected->message }}</h2></div>
<x-link class="btn w-fit" :href="'/'.$selected->project_id.'/intelligence?event='.$selected->id"><flux:icon.bolt class="size-4 green"/>{{ __('Trace this event') }}</x-link>
@if($selected->request_id)<x-link class="btn w-fit" :href="'/'.$selected->project_id.'/ops/tail?q='.rawurlencode('request_id:'.$selected->request_id)">{{ __('Related events') }} · {{ $selected->request_id }} →</x-link>@endif
@if($access==='admin' && $current)
@if($native)
<x-link class="btn" :href="'/'.$current->id.'/pipeline?source='.$selected->stream_id.'&native=1#native-rules'">{{ __('Native JSON rules') }}</x-link>
@else
<x-link class="btn" :href="'/'.$current->id.'/pipeline?source='.$selected->stream_id.'&example='.$selected->id.'#studio'">{{ __('Test this log in the parser') }}</x-link>
@endif
@endif
<p class="muted">{{ $selected->project }} / {{ $selected->stream }} · {{ $selected->environment }}</p>
@php
$near=DB::table('events as ev')->join('issues as ix','ix.id','=','ev.issue_id')->where('ix.stream_id',$selected->stream_id)->select('ev.id','ev.received','ev.level',DB::raw('coalesce(ix.summary,ev.message) as message'));
$before=(clone $near)->where('ev.id','<',$selected->id)->orderByDesc('ev.id')->limit(3)->get()->reverse();
$after=$near->where('ev.id','>',$selected->id)->orderBy('ev.id')->limit(3)->get();
@endphp
<details class="neighbors"><summary>{{ __('Nearby events · same stream, without filters') }}</summary>
@foreach($before->concat([$selected])->concat($after) as $other)
<button class="line w-full" @disabled($other->id===$selected->id) wire:click="$set('detail',{{ $other->id }})"><time>{{ substr($other->received,11) }}</time><span class="badge {{ $other->level }}">{{ $other->level }}</span><span class="truncate grow text-left">{{ $other->message }}</span></button>
@endforeach
</details>
@if($selected->severity >= $selected->incident_rank)
@include('console.incident')
@endif
@if(!empty($data['exception']))
<h2><flux:icon.exclamation-triangle class="cue gold"/>{{ __('Exception trace') }}</h2>
<pre><b>{{ $data['exception']['class']??'Exception' }}</b>
{{ $data['exception']['file']??'' }}{{ isset($data['exception']['line'])?':'.$data['exception']['line']:'' }}
@foreach((array)($data['exception']['trace']??[]) as $frame)
<span class="text-violet-300">#{{ $loop->index }}</span>  {{ is_string($frame)?$frame:json_encode($frame,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) }}
@endforeach</pre>
@endif

<div x-data="{tab:0}" class="space-y-3">
    <div class="tabs">
        @foreach(['Event overview','Fields','Raw'] as $i=>$tab)
        <button type="button" :class="{active:tab==={{ $i }}}" :aria-pressed="tab==={{ $i }}" @click="tab={{ $i }}">{{ __($tab) }}</button>
        @endforeach
    </div>
    @foreach([$summary, $fields] as $i=>$rows)
    <div x-show="tab==={{ $i }}" x-cloak>
        <dl class="event-fields">
        @foreach(array_slice($rows,0,150,true) as $key=>$value)
            <dt>{{ $key }}</dt><dd>
            @if(is_scalar($value) && (isset($indexed[$key]) || ($i===1 && array_key_exists($key,json_decode($selected->facets??'{}',true)))))
                @php($termValue=is_bool($value)?($value?'true':'false'):(string)$value)
                <div class="flex items-center gap-1 min-w-0">
                <button class="btn min-w-0" title="{{ __('Include') }}" data-key="{{ $key }}" data-value="{{ $termValue }}" @click="$wire.refine($el.dataset.key,$el.dataset.value)">{{ $termValue }} <flux:icon.plus class="size-3 shrink-0"/></button>
                <button class="btn" title="{{ __('Exclude') }}" data-key="{{ $key }}" data-value="{{ $termValue }}" @click="$wire.refine($el.dataset.key,$el.dataset.value,true)">−</button>
                </div>
            @else
                {{ is_string($value)?$value:json_encode($value) }}
            @endif
            </dd>
        @endforeach
        </dl>
        @if($i===1)<details class="mt-4"><summary>{{ __('JSON payload') }}</summary><x-snippet :label="__('JSON payload')" :code="$payload"/></details>@endif
    </div>
    @endforeach
    <div x-show="tab===2" x-cloak>
        @if($native && isset($data['message']))
            <p class="muted">{{ __('Native JSON bypasses the text parser. Stored values include masking.') }}</p>
            <x-snippet :label="__('Stored JSON')" :code="$original"/>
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
