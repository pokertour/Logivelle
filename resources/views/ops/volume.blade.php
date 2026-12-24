@php
$size = static function ($bytes) {
    $i = (int) min(4, floor(log(max(1, $bytes), 1024)));
    return number_format($bytes / (1024 ** $i), $i ? 2 : 0, '.', ' ').' '.['B','KiB','MiB','GiB','TiB'][$i];
};
$pending = $streams->sum('pending');
$saved = $stats->packed ? 100 * (1 - $stats->compressed / $stats->packed) : null;
@endphp
<div class="telemetry">
    <dl class="reading-grid">
        <div><dt><flux:icon.arrow-down-tray/>{{ __('Received') }}</dt><dd>{{ $size($stats->input) }}</dd></div>
        <div><dt><flux:icon.circle-stack/>{{ __('Payload storage') }}</dt><dd>{{ $size($stats->compressed + $pending) }}</dd></div>
        <div><dt><flux:icon.clock/>{{ __('Pending compression') }}</dt><dd>{{ $size($pending) }}</dd></div>
        <div><dt><flux:icon.chart-bar/>{{ __('Average per day') }} · 7 {{ __('days') }}</dt><dd>{{ $size($daily) }}</dd></div>
    </dl>
    <div class="volume-layout">
        <section class="data-sheet">
            <div class="sheet-heading"><h2>{{ __('Volume by stream') }}</h2><span class="muted">{{ __('Events') }} · {{ number_format($stats->total,0,'.',' ') }}</span></div>
            @if($streams->isNotEmpty())
            <table class="stream-table">
                <thead><tr>@foreach(['Stream','Events','Received','Payload storage','Traffic share'] as $heading)<th scope="col">{{ __($heading) }}</th>@endforeach</tr></thead>
                <tbody>
                @foreach($streams as $s)
                    @php($share = $stats->input ? $s->volume * 100 / $stats->input : null)
                    <tr wire:key="volume-{{ $s->id }}">
                        <th scope="row"><x-link :href="'/'.$project.'/pipeline?source='.$s->id">{{ $s->name }}</x-link></th>
                        <td data-label="{{ __('Events') }}">{{ number_format($s->amount,0,'.',' ') }}</td>
                        <td data-label="{{ __('Received') }}">{{ $size($s->volume) }}</td>
                        <td data-label="{{ __('Payload storage') }}">{{ $size($s->pending + ($blocks[$s->id] ?? 0)) }}</td>
                        <td data-label="{{ __('Traffic share') }}"><strong>{{ $share === null ? '—' : ($share > 0 && $share < .01 ? '< 0.01 %' : ($share < 100 && $share > 99.99 ? '> 99.99 %' : round($share,2).' %')) }}</strong></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            @else<p class="sheet-note">{{ __('No events') }}</p>@endif
        </section>
        <section class="data-sheet compression">
            <div class="sheet-heading"><h2>{{ __('Space saved') }}</h2><span class="tech-tag">Zstandard · gzip</span></div>
            <div class="packing">
                <div class="ring {{ $saved < 0 ? 'caution' : '' }}" style="--pct:{{ max(0, $saved ?? 0) }}%">
                    <strong>{{ $saved === null ? '—' : round($saved,1).'%' }}</strong>
                </div>
                <dl>
                    <dt>{{ __('JSON before compression') }}</dt><dd>{{ $size($stats->packed) }}</dd>
                    <dt>{{ __('Compressed') }}</dt><dd>{{ $size($stats->compressed) }}</dd>
                </dl>
            </div>
            <p class="sheet-note">{{ __('Archived payloads only, excluding SQL indexes.') }}</p>
        </section>
    </div>
    <section class="data-sheet">
        <div class="sheet-heading"><h2>{{ __('Projected incoming volume') }}</h2><flux:icon.arrow-trending-up class="size-5 muted"/></div>
        <dl class="forecast">
            @foreach([30,60,90] as $days)
            <div><dt>{{ $days }} {{ __('days') }}</dt><dd>{{ $size($daily * $days) }}</dd></div>
            @endforeach
        </dl>
        <p class="sheet-note">{{ __('Based on retained input over seven days. Excludes database overhead and future deletions. Short retention can underestimate traffic.') }}</p>
    </section>
</div>
