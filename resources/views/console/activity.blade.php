@php
    $totals = array_map(fn($i)=>array_sum(array_column($series,$i)), [0,1,2]);
    $peak = max(4,ceil(max(array_map('array_sum',$series))/4)*4);
    $format = fn($n)=>number_format($n,0,',',' ');
@endphp
<div class="metrics">
@foreach([['bolt','Événements',$stats->total],['squares-2x2','Groupes distincts',$stats->groups_count],['exclamation-circle','Groupes ouverts',$stats->pending],['exclamation-triangle','Erreurs',$totals[2]]] as [$icon,$caption,$amount])
<div class="panel metric"><div class="tile"><flux:icon :name="$icon" class="size-5"/></div><div><span class="muted">{{ $caption }}</span><strong>{{ $format($amount) }}</strong></div></div>
@endforeach
</div>
<section class="panel activity">
<div class="line"><h2>Activité par heure</h2>
<div class="legend">
@foreach(['Informations','Avertissements','Erreurs'] as $i=>$type)
<span><i class="c{{ $i }}"></i>{{ $type }} <b>{{ $format($totals[$i]) }}</b></span>
@endforeach
</div></div>
<div class="chart">
@foreach(range(0,4) as $tick)
<div class="gridline" style="bottom:{{ $tick*25 }}%"><small>{{ $format($peak*$tick/4) }}</small></div>
@endforeach
@foreach($series as $hour=>$values)
<div class="bar" tabindex="0">
@foreach($values as $i=>$value)
<span class="c{{ $i }}" style="height:{{ 100*$value/$peak }}%"></span>
@endforeach
<small>{{ sprintf('%02dh',$hour) }}</small>
<div class="tip">{{ $hour }} h UTC · {{ array_sum($values) }} événements<br>{{ $values[0] }} informations<br>{{ $values[1] }} avertissements<br>{{ $values[2] }} erreurs</div>
</div>
@endforeach
</div>
</section>
