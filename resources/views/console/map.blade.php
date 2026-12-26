@php
    $points=$charts[$i];
    $mode=$widget['type'];
    $label=__($mode==='security'?'Security map · warning and above':($mode==='heat'?'Heatmap':($mode==='points'?'Clustered locations':'World map')));
    $countries=$points->groupBy('code')->map(fn($group)=>$group->sum('hits'))->sortDesc();
@endphp
<div class="geo-widget" wire:key="geo-{{ $widget['key'] }}-{{ $i }}-{{ md5($points->toJson()) }}">
<div class="line flex-wrap"><b>{{ $label }}</b><button type="button" class="btn" @click="lvScreen($el.closest('.geo-widget'))" aria-label="{{ __('Full screen') }}"><flux:icon.arrows-pointing-out class="size-4"/></button><small class="muted">{{ __('Approximate locations') }} · Natural Earth</small></div>
@if($points->isEmpty())
<p class="muted py-5">{{ __('No mapped events. Check GeoLite2 City, the stream IP field and the selected period.') }}</p>
@else
<div class="geo-grid">
<div wire:ignore x-data="geoMap" data-widget="{{ $widget['key'] }}" data-mode="{{ $mode }}" data-rows="{{ $points->toJson() }}" @country="$wire.drill({{ $i }},$event.detail)">
<div x-ref="map" class="geo-map" aria-label="{{ $label }}"></div>
<small x-cloak x-show="failed">{{ __('Map unavailable. Use the country list.') }}</small>
</div>
<div class="geo-list">
@foreach($countries as $code=>$hits)
<button type="button" class="rank" data-code="{{ $code }}" @click="$wire.drill({{ $i }},$el.dataset.code)">
<span>{{ $code }}</span><strong>{{ number_format($hits) }}</strong>
<i style="width:{{ 100*$hits/max(1,$countries->first()) }}%"></i>
</button>
@endforeach
</div>
</div>
@if($points->count()>=500)<small>{{ __('Showing the 500 busiest locations') }}</small>@endif
@endif
</div>
