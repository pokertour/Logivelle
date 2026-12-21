@php
    $widgets = json_decode(auth()->user()->dashboard??'null',true)??['events','incidents','active','errors','chart'];
    $totals = array_map(fn($i)=>array_sum(array_column($series,$i)), [0,1,2]);
    $peak = max(4,ceil(max(array_map('array_sum',$series))/4)*4);
    $format = fn($n)=>number_format($n,0,',',' ');
@endphp
@if(array_diff($widgets,['chart']))
<div class="metrics" style="grid-template-columns:repeat(auto-fit,minmax(min(180px,100%),1fr))">
@foreach([['bolt',__('Events'),$stats->total],['squares-2x2',__('Incidents'),$stats->groups_count],['exclamation-circle',__('Active incidents'),$stats->pending],['exclamation-triangle',__('Errors'),$totals[2]]] as [$icon,$caption,$amount])
@continue(!in_array(['events','incidents','active','errors'][$loop->index],$widgets,true))
<div class="panel metric"><div class="tile"><flux:icon :name="$icon" class="size-5"/></div><div><span class="muted">{{ $caption }}</span><strong>{{ $format($amount) }}</strong></div></div>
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
<div class="chart">
@foreach(range(0,4) as $tick)
<div class="gridline" style="bottom:{{ $tick*25 }}%"><small>{{ $format($peak*$tick/4) }}</small></div>
@endforeach
@foreach($series as $hour=>$values)
<div class="bar" style="--index:{{ $loop->index }}" tabindex="0">
@foreach($values as $i=>$value)
<span class="c{{ $i }}" style="height:{{ 100*$value/$peak }}%"></span>
@endforeach
@if($hour%4===0)<small>{{ $ticks[$hour] }}</small>@endif
<div class="tip">{{ $ticks[$hour] }} UTC · {{ array_sum($values) }} {{ __('events') }}<br>{{ $values[0] }} {{ __("Information") }}<br>{{ $values[1] }} {{ __('warnings') }}<br>{{ $values[2] }} {{ __('errors') }}</div>
</div>
@endforeach
</div>
</section>

@endif
