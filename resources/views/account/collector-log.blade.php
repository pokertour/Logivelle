@php
$diag=json_decode($target->diagnostics??'{}',true);
$entries=$diag['events']??[];
$labels=\App\CollectorDiagnostics::LABELS;
@endphp
<details class="agent-options w-full min-w-0" wire:ignore.self wire:key="diagnostics-{{ $host?'host':'route' }}-{{ $target->id }}">
<summary class="line flex-wrap"><b><flux:icon.heart class="cue blue"/>{{ $host ? __('Agent diagnostics') : __('Diagnostic history') }}</b>
<small class="muted">{{ count($entries) }} · {{ $agent->seen??'—' }} UTC</small></summary>
<div class="space-y-3 p-4">
@if($host && $diag)
@php
$report=json_decode($target->reported_config??'{}',true);
$capacity=($report['ceiling']??0)*($report['values']['buffer_percent']??100)/100;
$fill=$capacity?round(100*($report['used']??0)/$capacity,1):null;
@endphp
<div class="vitals agent-stats">
@foreach(['Buffer'=>$fill===null?'—':$fill.' %','Estimated time to full'=>isset($diag['eta'])?ceil($diag['eta']/60).' min':'—','Oldest queued log'=>isset($diag['oldest'])?gmdate('Y-m-d H:i:s',$diag['oldest']).' UTC':'—','Discarded since last sync'=>$diag['lost']??0] as $metric=>$value)
<div><small>{{ __($metric) }}</small><strong @class(['text-amber-500'=>$metric==='Buffer'&&$fill>=75&&$fill<90,'text-red-500'=>($metric==='Buffer'&&$fill>=90)||($metric==='Discarded since last sync'&&$value)])>{{ $value }}</strong></div>
@endforeach
</div>
<small class="muted">{{ __('Estimate based on recent net growth. No estimate when stable or draining.') }}</small>
@endif
<div class="max-h-80 overflow-y-auto diag-timeline">
@forelse($entries as $entry)
<div class="py-2 flex flex-wrap items-center gap-2 text-sm">
<time class="muted font-mono text-xs">{{ gmdate('Y-m-d H:i:s',$entry['at']) }}</time>
<span @class(['state','ignored'=>$entry['code']==='paused','text-amber-500'=>in_array($entry['code'],['warning','delayed']),'resolved'=>in_array($entry['code'],['online','normal','running','drained']),'open'=>in_array($entry['code'],['offline','critical','denied','missing','unauthorized','unavailable'])])>{{ __($labels[$entry['code']]) }}</span>
@if($host && $entry['route'])<span class="break-all">{{ $rules->firstWhere('id',$entry['route'])?->source??'#'.$entry['route'] }}</span>@endif
@if($entry['count'])<b>× {{ $entry['count'] }}</b>@endif
</div>
@empty<p class="muted">{{ __('No diagnostic events recorded yet.') }}</p>@endforelse
</div>
@if(!$host && in_array($entries[0]['code']??'',['denied','missing','unavailable']))
@php
$kind=$entries[0]['kind'];
$kind=match(strtok($target->source,':')){'unit'=>'journald','compose','docker'=>'docker','file'=>'file',default=>$kind};
$hint=match($kind){
'journald'=>['Check journal access. Grant systemd-journal only if authorized, then restart the agent.','sudo -u logivelle-agent journalctl -n 1 --no-pager'],
'docker'=>['Check Docker endpoint access and the discovery proxy.','sudo -u logivelle-agent docker ps'],
'file'=>['Check the file path, read permission and access to parent directories.','read -r -p "Path: " path && namei -l -- "$path" && sudo -u logivelle-agent test -r "$path"'],
default=>['Check the source alias and service logs.','sudo journalctl -u logivelle-agent -n 30 --no-pager']};
@endphp
<p>{{ __($hint[0]) }}</p>
<x-snippet label="Linux · systemd" :code="$hint[1]"/>
@if($kind==='journald')<x-snippet :label="__('Optional journal access')" code="sudo usermod -aG systemd-journal logivelle-agent && sudo systemctl restart logivelle-agent"/>@endif
@endif
</div>
</details>
