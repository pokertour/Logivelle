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
@if($state!=='Applied')
<details><summary>{{ __('Reported → desired') }}</summary>
@include('account.settings-diff',['changes'=>\App\AgentSettings::diff($report['values'],$settings)])
</details>
@endif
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
<div class="grid gap-3 mt-2 sm:grid-cols-2">
@php
$discovery=$report['discovery']??[];
$roots=$discovery['roots']??[];
$dockerHelp=match($discovery['docker']??''){
    'cli'=>__('Install the Docker CLI on the agent and restart it.'),
    'socket'=>__('Configure DOCKER_HOST with a restricted proxy and restart the agent.'),
    'failed'=>__('Docker did not respond. Check the proxy and permissions.'),
    default=>__('Use the Docker CLI and a restricted proxy on the host.'),
};
@endphp
@foreach($kinds as $kind=>$label)
@php($available=in_array($kind,$report['standby']))
<div class="rounded-md border border-current/15 p-3 space-y-2 min-w-0">
<label class="flex items-center gap-2"><input type="checkbox" name="inventories[]" value="{{ $kind }}" @disabled(!$available) @checked($available && in_array($kind,$settings['inventories']))>
<b>{{ $label }}</b>
@if(!$available)<small class="muted">{{ __('Unavailable') }}</small>@endif
</label>
@if($kind==='docker')
<small class="block muted">{{ !$available || ($discovery['docker']??'')==='failed' ? $dockerHelp : __('Discover containers by name, image and Compose project.') }}</small>
<a class="text-teal-500" href="https://github.com/pokertour/Logivelle-Agent#docker-access" target="_blank" rel="noopener">{{ __('Docker setup') }} <flux:icon.arrow-up-right class="inline-block size-3.5 shrink-0 align-middle" aria-hidden="true"/></a>
@if(!$available || ($discovery['docker']??'')==='failed')
@include('account.docker-systemd')
@endif
@elseif($kind==='file')
@if($roots)
<small class="block muted break-all">{{ __('Allowed folders') }} · {{ implode(', ',$roots) }}</small>
<label>{{ __('One file or pattern per line') }}
<textarea name="file_patterns" rows="3" maxlength="2100" class="ctrl w-full font-mono" placeholder="/var/log/nginx/access.log">{{ implode("\n",$settings['paths']??(!in_array('file',$settings['inventories']) && in_array('/var/log',$roots)?['/var/log/*.log']:[])) }}</textarea></label>
<small class="block muted">{{ __('Use *.log in a specific folder, or select syslog, messages or secure.') }}</small>
@foreach($discovery['checks'] as $check)
<div class="break-all text-xs"><code>{{ $check['path'] }}</code> · {{ $check['count'] }} · {{ match($check['status']){'ok'=>__('Readable'),'missing'=>__('Folder missing'),'denied'=>__('Check read permissions'),'limited'=>__('Scan limit reached'),default=>__('No matching files')} }}</div>
@endforeach
@else
<small class="muted">{{ __('For custom paths use agent 0.13+ in central mode with file_roots enabled.') }}</small>
@endif
@else
<small class="muted">{{ $kind==='journald' ? __('Requires journalctl and permission to read the journal.') : __('Local UDP listener on port 5514 in central mode.') }}</small>
@endif
</div>
@endforeach
</div></fieldset>
<small class="muted">{{ __('After sync, associate discovered sources with streams to start collecting.') }}</small>

<div class="flex flex-wrap gap-2">
<button class="btn primary" name="operation" value="save">{{ __('Apply at next sync') }}</button>
@if(isset($desired['previous']))
<button class="btn" formnovalidate name="operation" value="rollback">{{ __('Restore previous settings') }}</button>
@endif
<button class="btn" formnovalidate name="operation" value="reset">{{ __('Restore server defaults') }}</button>
</div>
@if(!empty($desired['history']))
<details><summary>{{ __("Previous → desired") }}</summary>
@include("account.settings-diff",["changes"=>\App\AgentSettings::diff($desired["history"][0]["values"],$settings)])
</details>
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
