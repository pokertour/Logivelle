@php
$size = function($bytes) {
 $i=$bytes>0?min(4,(int)floor(log($bytes,1024))):0;
 return number_format($bytes/(1024**$i),$i?2:0,'.',' ').' '.['B','KiB','MiB','GiB','TiB'][$i];
};
@endphp
<div class="metrics">
@foreach([__('Received')=>$stats->input,__('Compressed')=>$stats->compressed,__('Pending compression')=>$streams->sum('pending'),__('Average per day')=>$daily] as $label=>$value)
<div class="panel metric"><div><span class="muted">{{ $label }}</span><strong>{{ $size($value) }}</strong></div></div>
@endforeach
</div>
<section class="card space-y-4">
<h2>{{ __('Volume by stream') }}</h2>
@forelse($streams as $s)
<div class="space-y-2">
<div class="line flex-wrap"><b>{{ $s->name }} · {{ $s->amount }}</b><span>{{ __('Received') }} {{ $size($s->volume) }} · {{ __('Payload storage') }} {{ $size($s->pending+($blocks[$s->id]??0)) }}</span></div>
<meter class="w-full" min="0" max="{{ max(1,$stats->input) }}" value="{{ $s->volume }}" aria-label="{{ $s->name }}"></meter>
</div>
@empty<p class="muted">{{ __('No events') }}</p>@endforelse
</section>
<section class="card space-y-4">
<h2>{{ __('Projected incoming volume') }}</h2>
<p class="muted">{{ __('Based on retained input over seven days. Excludes database overhead and future deletions. Short retention can underestimate traffic.') }}</p>
<div class="line flex-wrap">@foreach([30,60,90] as $days)<div><p class="muted">{{ $days }} {{ __('days') }}</p><h2>{{ $size($daily*$days) }}</h2></div>@endforeach</div>
</section>
