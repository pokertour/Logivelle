<div aria-hidden="true" class="signal-field">
<svg viewBox="0 0 1600 960" preserveAspectRatio="xMidYMid slice" fill="none">
@foreach([0,1] as $side)
<g transform="{{ $side ? 'translate(1600 960) rotate(180)' : '' }}">
@for($i=0;$i<19;$i++)
@php
    $y = 64 + 46 * $i;
    $x = 95 + ($i * 73 % 235);
    $end = 390 + $i * 11;
    $bend = $i < 9 ? 1 : -1;
    $route = "M-20 $y H$x l".(34+$i%3*12).' '.($bend*(34+$i%3*12)).' H'.(470+$i*6).' L'.(470+$i*6+abs($end-$y-$bend*(34+$i%3*12)))." $end H820";
@endphp
<path d="{{ $route }}" stroke="currentColor" opacity="{{ $i%3===0 ? '.32' : '.14' }}"/>
<circle cx="{{ $x }}" cy="{{ $y }}" r="3" fill="var(--bg)" stroke="currentColor" opacity=".65"/>
@if($i%3!==1)
<path class="packet" pathLength="1000" d="{{ $route }}" style="animation-duration:{{ 6+($i%5) }}s;animation-delay:-{{ ($i*13+$side*5)%17 }}.3s"/>
@endif
@endfor
</g>
@endforeach
</svg>
</div>
