<div class="telemetry health" data-panel>
    @php
        $late = !$last || $last < now()->subMinutes(3)->timestamp;
        $groups = [
            'Services' => ['Scheduler heartbeat'=>'signal','Database latency'=>'circle-stack','Pending alerts'=>'bell','Archive failures'=>'archive-box'],
            'Resources' => ['Disk free'=>'server','Host load · 1 min'=>'cpu-chip','Container memory'=>'cube','PHP memory'=>'code-bracket'],
        ];
    @endphp
    <div class="line flex-wrap">
        <h2><flux:icon.heart class="cue green"/>{{ __('Instance health') }}</h2>
        <button type="button" class="btn" wire:click="$refresh" wire:loading.attr="disabled"><flux:icon.arrow-path class="size-4" wire:loading.class="animate-spin"/>{{ __('Refresh') }} · {{ now()->format('H:i:s') }} UTC</button>
    </div>
    @if($late)
        <p role="status" class="health-warning caution"><flux:icon.exclamation-triangle class="size-5 shrink-0"/>{{ __('No recent scheduler heartbeat. Check the scheduler and shared cache.') }}</p>
    @endif
    @foreach($groups as $title=>$fields)
        <section>
            <h3>{{ __($title) }}</h3>
            <dl class="reading-grid">
                @foreach($fields as $label=>$icon)
                    @php($alert = ($label==='Scheduler heartbeat' && $late) || ($label==='Archive failures' && $metrics[$label]>0))
                    <div>
                        <dt><flux:icon :name="$icon"/>{{ __($label) }}</dt>
                        <dd @class(['caution'=>$alert,'positive'=>!$alert && in_array($label,['Scheduler heartbeat','Archive failures']),'waiting'=>$label==='Pending alerts' && $metrics[$label]>0])>{{ $metrics[$label] }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
    @endforeach
    <div class="data-sheet">
        <div class="sheet-heading"><h2><flux:icon.circle-stack class="cue blue"/>{{ __('Estimated local space remaining') }}</h2>
            <b>{{ $remaining===null?'—':$remaining.' '.__('days') }}</b></div>
        <p class="sheet-note">{{ __('Based on local free space over 1–7 days. Requires a net decrease and 24 hours of history. Excludes remote databases and storage.') }}</p>
    </div>
    <section class="data-sheet">
        <div class="sheet-heading"><h2><flux:icon.globe-alt class="cue blue"/><span>{{ __('Unassigned requests') }} <span class="whitespace-nowrap muted">· 24 h</span></span></h2><span class="muted">{{ $counts->sum() }}</span></div>
        <div class="sheet-note"><x-http-counts :counts="$counts"/></div>
        <p class="sheet-note">{{ __('Requests blocked before Laravel are invisible here. Check your reverse proxy.') }}</p>
    </section>
</div>
