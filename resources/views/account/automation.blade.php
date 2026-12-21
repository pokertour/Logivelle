<details class="card space-y-4 fleet-tools" wire:ignore.self x-data="{q:''}">
<summary><flux:icon.adjustments-horizontal class="cue purple"/> {{ __('Fleet automation') }} · {{ $templates->count() }} {{ __('Templates') }} · {{ $automation->count() }} {{ __('Rules') }}</summary>
<div class="line flex-wrap">
<h2>{{ __('Configuration templates') }}</h2>
<small class="muted">{{ __('Copy desired settings without keys, routes or update policies.') }}</small>
</div>
<form wire:submit="storeTemplate" class="flex flex-wrap gap-2">
<select class="ctrl grow min-w-0" wire:model="copyAgent" aria-label="{{ __('Copy from agent') }}">
<option value="0">{{ __('Copy from agent') }}</option>
@foreach($agents as $host)
@if($host->reported_config)<option value="{{ $host->id }}">{{ $host->name }} · v{{ \App\AgentSettings::current($host)['revision'] }}</option>@endif
@endforeach
</select>
<input class="ctrl grow min-w-0" required maxlength="80" wire:model="templateName" placeholder="{{ __('Template name') }}" aria-label="{{ __('Template name') }}">
<button class="btn" wire:loading.attr="disabled"><flux:icon.plus class="size-4"/>{{ __('Save template') }}</button>
</form>
@foreach($templates as $model)
<div wire:key="model-{{ $model->id }}" class="line flex-wrap">
<details class="grow min-w-0"><summary class="break-all">{{ $model->name }}</summary>
@include('account.settings-diff',['changes'=>\App\AgentSettings::diff(\App\AgentSettings::DEFAULTS,json_decode($model->settings,true))])
</details>
<x-confirm :message="__('Delete template? Applied settings will stay in place.')" :action="'$wire.deleteAutomation(\'template\','.$model->id.')'">{{ __('Delete') }}</x-confirm>
</div>
@endforeach
<div class="fleet-grid">
<div class="min-w-0 space-y-2">
<div class="line"><h2>{{ __('Target agents') }}</h2><small class="muted" x-text="$wire.hosts.length+' / 50'"></small></div>
<input class="ctrl w-full" type="search" x-model="q" placeholder="{{ __('Search hosts') }}" aria-label="{{ __('Search hosts') }}">
<div class="fleet-list">
@foreach($agents as $host)
<label wire:key="target-{{ $host->id }}" data-host="{{ $host->name }}" x-show="$el.dataset.host.toLowerCase().includes(q.toLowerCase())">
<input type="checkbox" wire:model.live="hosts" value="{{ $host->id }}">
<span class="break-all">{{ $host->name }}</span>
<small class="muted ml-auto">v{{ \App\AgentSettings::current($host)['revision'] }} @if($host->docker_watch!==null) · Docker 🔔 @endif</small>
</label>
@endforeach
</div>
</div>
<div class="min-w-0 space-y-3">
<h2>{{ __('Bulk action') }}</h2>
<select class="ctrl w-full" aria-label="{{ __('Bulk action') }}" wire:model.live="operation">
@foreach(['template'=>'Apply template','rule'=>'Automatic association','watch'=>'Notify on new Docker containers','unwatch'=>'Stop Docker notifications'] as $value=>$label)
<option value="{{ $value }}">{{ __($label) }}</option>
@endforeach
</select>
@if($operation==='template')
<select class="ctrl w-full" wire:model.live="templateId" aria-label="{{ __('Templates') }}">
<option value="0">{{ __('Choose a template') }}</option>
@foreach($templates as $model)<option value="{{ $model->id }}">{{ $model->name }}</option>@endforeach
</select>
<p class="muted">{{ __('Replaces collection settings on all selected hosts. Each host keeps its own rollback history.') }}</p>
@elseif($operation==='rule')
<select class="ctrl w-full" wire:model.live="sourceKind" aria-label="{{ __('Source type') }}">
<option value="docker">Docker</option><option value="journald">Journald</option><option value="file">{{ __('Files') }}</option>
</select>
<input class="ctrl w-full font-mono" wire:model.live.debounce.300ms="pattern" maxlength="128" placeholder="{{ ['docker'=>'familytree-*','file'=>'/var/log/nginx/*.log','journald'=>'ssh*.service'][$sourceKind]??'' }}" aria-label="{{ __('Name pattern') }}">
<select class="ctrl w-full" wire:model.live="destination" aria-label="{{ __('Stream') }}">
<option value="0">{{ __('Choose a stream') }}</option>
@foreach($streams as $stream)<option value="{{ $stream->id }}">{{ $stream->project }} / {{ $stream->name }}</option>@endforeach
</select>
<p class="muted">{{ __('Case-sensitive names. * matches within one path segment. Every minute, associate current and future matches. Existing, ignored and ambiguous sources are skipped.') }}</p>
@else
<p class="muted">{{ __('Instance administrators receive inbox notifications. Existing containers form the baseline. Enable Docker discovery on the host first.') }}</p>
@endif
<button type="button" class="btn" wire:click="planFleet" wire:loading.attr="disabled">{{ __('Preview changes') }}</button>
</div>
</div>
@if($preview)
<div class="fleet-preview space-y-3">
@foreach($preview as $line)
<div><b>{{ $line['host'] }} · v{{ $line['revision'] }}</b>
@if($line['blocked'])<p role="alert" class="text-red-500">{{ $operation==='rule'?__('Duplicate rule or unauthorized destination.'):__('Check the agent report, supported inputs and folder permissions.') }}</p>
@elseif(isset($line['diff']))@include('account.settings-diff',['changes'=>$line['diff']])
@elseif(isset($line['count']))<p class="muted break-all">{{ __('Matching sources') }} · {{ $line['count'] }} · {{ implode(', ',$line['examples']) }}{{ $line['count']>10?' …':'' }}</p>
@else<p>{{ $line['watch']?__('Enabled'):__('Disabled') }} → {{ $operation==='watch'?__('Enabled'):__('Disabled') }}</p>
@endif</div>
@endforeach
@if(!collect($preview)->contains('blocked',true))
<button type="button" class="btn primary" wire:loading.attr="disabled" wire:click="planFleet(true)">{{ __('Confirm changes') }} · {{ count($preview) }}</button>
@endif
</div>
@endif
@if($automation->isNotEmpty())
<h2>{{ __('Active rules') }}</h2>
@foreach($automation as $auto)
@php($dest=$streams->get($auto->stream_id))
<div class="line flex-wrap" wire:key="auto-{{ $auto->id }}">
<span class="break-all">{{ $agents->firstWhere('id',$auto->agent_id)?->name }} · {{ $auto->kind }} <code>{{ $auto->pattern }}</code> → {{ $dest?->project }} / {{ $dest?->name??__('Unavailable') }}</span>
<x-confirm :message="__('Delete rule? Existing routes will stay in place.')" :action="'$wire.deleteAutomation(\'rule\','.$auto->id.')'">{{ __('Delete') }}</x-confirm>
</div>
@endforeach
@endif
</details>
