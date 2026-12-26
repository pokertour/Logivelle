@php
    $widgets = json_decode(auth()->user()->dashboard??'null',true)??['events','incidents','active','errors','chart'];
    $totals = array_map(fn($i)=>array_sum(array_column($series,$i)), [0,1,2]);
    $peak = max(4,ceil(max(array_map('array_sum',$series))/4)*4);
    $format = fn($n)=>number_format($n,0,'.',app()->isLocale('fr') ? ' ' : ',');
@endphp
@if($previous)
<div class="comparison-caption muted">{{ __('Previous period') }} · {{ $previous->from }} → {{ $previous->until }} UTC</div>
@endif
@if(array_diff($widgets,['chart']))
<div class="metrics overview-metrics">
@foreach([['bolt',__('Events'),$stats->total],['squares-2x2',__('Incidents'),$stats->groups_count],['exclamation-circle',__('Active incidents'),$stats->pending],['exclamation-triangle',__('Errors'),$totals[2]]] as [$icon,$caption,$amount])
@continue(!in_array(['events','incidents','active','errors'][$loop->index],$widgets,true))
@php
    $trend=match($loop->index){
        0=>array_map('array_sum',$series),
        3=>array_column($series,2),
        default=>$trends[$loop->index]
    };
    $high=max(1,max($trend));
@endphp
<div class="panel metric"><div class="tile"><flux:icon :name="$icon" class="size-5"/></div><div><span class="muted">{{ $caption }}</span><strong>{{ $format($amount) }}</strong>
@if($previous)
    @php($prior = [$previous->total,$previous->groups_count,$previous->pending,$previous->errors][$loop->index])
    <small class="metric-change">{{ $format($prior) }} · {{ __('Difference') }} {{ $amount>$prior?'+':'' }}{{ $format($amount-$prior) }} @if($prior) ({{ sprintf('%+.1f',100*($amount-$prior)/$prior) }}%) @endif</small>
@endif
</div>
<svg class="lv-spark" viewBox="0 0 96 30" aria-hidden="true">
<polyline fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" points="@foreach($trend as $j=>$n){{ 2+4*$j }},{{ 28-round(25*$n/$high) }} @endforeach"/>
</svg></div>
@endforeach
</div>
@endif
@if(in_array('chart',$widgets,true))
<section class="panel activity">
<div class="line"><h2><flux:icon.chart-bar class="cue green"/>{{ __('Activity') }}</h2>
<div class="legend">
@foreach([__('Information'),__('Warnings'),__('Errors')] as $i=>$type)
<span><i class="c{{ $i }}"></i>{{ $type }} <b>{{ $format($totals[$i]) }}</b></span>
@endforeach
</div></div>
<button type="button" class="btn mt-2" wire:click="$toggle('calendar')" aria-expanded="{{ $calendar?'true':'false' }}"><flux:icon.calendar class="size-4"/>{{ __('Activity calendar') }}</button>
@if($calendarDays)
<div class="lv-calendar">
    <small class="muted">{{ array_key_first($calendarDays) }} → {{ array_key_last($calendarDays) }} UTC · {{ __('Retained events') }}</small>
    <div>
        @foreach($calendarDays as $date=>$hits)
            <button type="button" aria-label="{{ $date }} · {{ $hits }}" title="{{ $date }} · {{ $hits }}" style="--power:{{ round(8+92*sqrt($hits/max(1,max($calendarDays)))) }}%" wire:click="period('custom','{{ $date }}T00:00:00','{{ $date }}T23:59:59')"></button>
        @endforeach
    </div>
</div>
@endif
<div class="lv-heat">
@foreach($series as $hour=>$values)
@php($tip=$ticks[$hour].' UTC · '.array_sum($values).' '.__('events'))
<button title="{{ $tip }}" aria-label="{{ $tip }}" style="--power:{{ round(10+90*sqrt(array_sum($values)/$peak)) }}%" @click="$el.closest('.dashboard-activity').querySelectorAll('.bar')[{{ $hour }}].focus()"></button>
@endforeach
</div>
<p class="chart-help muted" id="chart-help">{{ __('Drag to zoom or use the arrow keys and Enter.') }}</p>
<div class="chart brush" data-start="{{ $start->timestamp }}" data-width="{{ $width }}" data-end="{{ $end->timestamp }}" role="group" aria-label="{{ __('Activity') }} · UTC" aria-describedby="chart-help" x-data="{cursor:0,a:null,b:null, pick(e){let r=this.$el.getBoundingClientRect();return Math.max(0,Math.min(23,Math.floor(24*(e.clientX-r.left)/r.width)))},zoom(i,j){
 let {start,width,end}=this.$root.dataset; let t=Number(start),w=Number(width),finish=Number(end);
 let fmt=v=>new Date(v*1000).toISOString().slice(0,19);
 let l=t+w*Math.min(i,j),h=Math.min(finish,t+w*(Math.max(i,j)+1)-1);
 this.a=null;this.b=null;if(h>l)this.$wire.period('custom',fmt(l),fmt(h))
}}" @pointerdown.left="a=b=pick($event);$el.setPointerCapture($event.pointerId)" @pointermove="if(a!==null)b=pick($event)" @pointerup="if(a!==null)zoom(a,pick($event))" @pointercancel="a=b=null">
<div x-cloak x-show="a!==null" class="selection" :style="{left:100*Math.min(a,b)/24+'%',width:100*(Math.abs(a-b)+1)/24+'%'}"></div>
@foreach(range(0,4) as $tick)
<div class="gridline" style="bottom:{{ $tick*25 }}%"><small>{{ $format($peak*$tick/4) }}</small></div>
@endforeach
@foreach($series as $hour=>$values)
<div class="bar" data-hour="{{ $hour }}" role="button" aria-label="{{ $ticks[$hour] }} UTC · {{ $format(array_sum($values)) }} {{ __('events') }} · {{ __('Information') }} {{ $values[0] }} · {{ __('Warnings') }} {{ $values[1] }} · {{ __('Errors') }} {{ $values[2] }}"
    :tabindex="cursor==={{ $hour }}?0:-1" @focus="cursor={{ $hour }}"
    @keydown.left.prevent="$root.querySelectorAll('.bar')[cursor-1]?.focus()"
    @keydown.right.prevent="$root.querySelectorAll('.bar')[cursor+1]?.focus()"
    @keydown.enter.prevent="zoom(cursor,cursor)" @keydown.space.prevent="zoom(cursor,cursor)" style="--index:{{ $hour }}">
@foreach($values as $i=>$value)
<span class="c{{ $i }}" style="height:{{ 100*$value/$peak }}%"></span>
@endforeach
@if($hour%4===0)<small @class(['minor-tick'=>$hour%8!==0])>{{ $ticks[$hour] }}</small>@endif
<div class="tip">{{ $ticks[$hour] }} UTC · {{ array_sum($values) }} {{ __('events') }}<br>{{ $values[0] }} {{ __("Information") }}<br>{{ $values[1] }} {{ __('warnings') }}<br>{{ $values[2] }} {{ __('errors') }}</div>
</div>
@endforeach
</div>
</section>

@endif
