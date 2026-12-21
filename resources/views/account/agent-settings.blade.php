@php
$desired=\App\AgentSettings::current($agent);
$report=json_decode($agent->reported_config??'null',true);
$settings=$desired['values'];
$state=\App\AgentSettings::status($agent);
$kinds=['docker'=>'Docker','journald'=>'Journald','file'=>__('Files'),'syslog'=>'Syslog'];
@endphp
<details class="agent-options" wire:ignore.self wire:key="settings-{{ $agent->id }}">
<summary class="line flex-wrap">
<b><flux:icon.adjustments-horizontal class="cue purple"/>{{ __('Collector settings') }}</b>
<span @class(['state','resolved'=>$state==='Applied','open'=>$state==='Rejected','ignored'=>!in_array($state,['Applied','Rejected'])])>{{ __($state) }} · v{{ $desired['revision'] }}</span>
</summary>
@if($report)
<div class="space-y-4 p-4" wire:key="edit-{{ $agent->id }}-{{ $desired['revision'] }}">
<p class="muted">{{ __('Last reported') }} · v{{ $report['revision'] }} · {{ $agent->seen }} UTC
<br>{{ __('Sync interval') }} {{ $report['values']['interval'] }} s · {{ __('Batch size') }} {{ $report['values']['batch'] }} · {{ __('Buffer') }} {{ round($report['used']/1048576,2) }} / {{ round($report['ceiling']*$report['values']['buffer_percent']/104857600,2) }} MiB</p>
@if($state==='Rejected')<p role="alert">{{ __('Agent rejected these settings. Check local permissions or restore defaults.') }}</p>@endif
<form data-panel-form method="post" action="/admin/agents/{{ $agent->id }}/settings" class="space-y-4">@csrf
<input type="hidden" name="revision" value="{{ $desired['revision'] }}">
<div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
<label>{{ __('Sync interval') }} (s)<input class="ctrl w-full" required type="number" min="10" max="30" name="interval" value="{{ $settings['interval'] }}"></label>
<label>{{ __('Batch size') }}<input class="ctrl w-full" required type="number" min="1" max="50" name="batch" value="{{ $settings['batch'] }}"></label>
<label>{{ __('Buffer') }} (%)<input class="ctrl w-full" required type="number" min="10" max="100" name="buffer_percent" value="{{ $settings['buffer_percent'] }}"></label>
<label>{{ __('Default environment') }}<input class="ctrl w-full" maxlength="80" name="environment" value="{{ $settings['environment'] }}" placeholder="production"></label>
</div>
<small class="muted">{{ __('Local buffer limit') }} · {{ round($report['ceiling']/1048576,2) }} MiB. {{ __('Existing logs are kept. New logs may be dropped when full.') }}</small>
@if(empty($report['central']))
<fieldset><legend>{{ __('Disable collection for') }}</legend>
<div class="flex flex-wrap gap-4 mt-2">
@foreach($kinds as $kind=>$label)
<label class="flex gap-2 items-center"><input type="checkbox" name="disabled[]" value="{{ $kind }}" @checked(in_array($kind,$settings['disabled']))>{{ $label }}</label>
@endforeach
</div></fieldset>
@endif
<fieldset><legend>{{ __('Enable inputs and discovery') }}</legend>
<div class="flex flex-wrap gap-4 mt-2">
@forelse($report['standby'] as $kind)
<label class="flex gap-2 items-center"><input type="checkbox" name="inventories[]" value="{{ $kind }}" @checked(in_array($kind,$settings['inventories']))>{{ $kinds[$kind] }}</label>
@empty<small class="muted">{{ __('No optional inputs reported. Check host permissions.') }}</small>@endforelse
</div></fieldset>
<div class="flex flex-wrap gap-2">
<button class="btn primary" name="operation" value="save">{{ __('Apply at next sync') }}</button>
@if(isset($desired['previous']))
<button class="btn" formnovalidate name="operation" value="rollback">{{ __('Restore previous settings') }}</button>
@endif
<button class="btn" formnovalidate name="operation" value="reset">{{ __('Restore server defaults') }}</button>
</div>
@if(!empty($desired['history']))
<details class="space-y-2"><summary>{{ __('Version history') }}</summary>
<label>{{ __('Restore a server revision') }}
<select class="ctrl w-full" name="target">
@foreach($desired['history'] as $entry)
<option value="{{ $entry['revision'] }}">v{{ $entry['revision'] }} · {{ $entry['updated']??__('Initial settings') }} · {{ $entry['values']['interval'] }} s · {{ $entry['values']['batch'] }} · {{ $entry['values']['environment'] }}</option>
@endforeach
</select></label>
<button class="btn" formnovalidate name="operation" value="restore">{{ __('Restore as a new revision') }}</button>
</details>
@endif
</form>
</div>
@else
<p class="muted p-4">{{ __('Update the agent and wait for its first settings report.') }}</p>
@endif
</details>
