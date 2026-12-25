<div class="space-y-4" data-panel>
@if($agents->contains(fn($item)=>$item->seen && $item->seen>=now()->subSeconds(90)->toDateTimeString() && \App\AgentSettings::status($item)==='Pending'))
<span wire:poll.5s class="sr-only">{{ __('Pending') }}</span>
@endif
<section class="card space-y-3">
<div class="line flex-wrap"><h2><flux:icon.server class="cue blue"/>Agents · {{ $agents->count() }}</h2>
<x-link class="btn" href="/admin/fleet">{{ __("Fleet operations") }} →</x-link>
</div>
<p class="muted">{{ __('Register one agent per host. Only explicitly routed sources can send logs.') }}</p>
<p class="muted">{{ __('Hybrid enrollment requires Agent 0.6+ and OpenSSL 3.5+ on both hosts.') }}</p>
<form data-panel-form data-clear class="agent-create" method="post">@csrf
<input type="hidden" name="action" value="create"><input required maxlength="80" name="name" class="ctrl grow min-w-0" aria-label="{{ __('Agent name') }}" placeholder="vm-docker-03">
<x-hybrid-toggle/>
<button class="btn primary">{{ __('Register agent') }}</button></form>
@if(session('agent_key'))<x-snippet :label="__('Single-use enrollment token. Copy now and start the agent within one hour.')" :code="decrypt(session('agent_key'))"/>@endif
@include('account.agent-install')
</section>
@include('account.automation')
<div class="line flex-wrap"><p class="muted">{{ __('Snapshot') }} · {{ now()->format('H:i:s') }} UTC</p><button type="button" class="btn" wire:click="$refresh" wire:loading.attr="disabled">{{ __('Refresh') }}</button></div>
<details wire:ignore.self class="card"><summary>{{ __('Agent updates') }} · {{ $release['version']??'—' }}</summary>
@include('account.fleet')
</details>
<div class="space-y-2" x-data="{query:'',state:'',revision:0}" @agents-refreshed.window="revision++">
<div class="agent-filter">
<input type="search" class="ctrl grow" x-model="query" placeholder="{{ __('Search host, source or application') }}" aria-label="{{ __('Search host, source or application') }}">
<select class="ctrl" x-model="state" aria-label="{{ __('Status') }}">
<option value="">{{ __('All agents') }}</option>
@foreach(['online'=>'Online','offline'=>'Offline','pending'=>'Awaiting connection','queue'=>'Queued logs'] as $value=>$label)<option value="{{ $value }}">{{ __($label) }}</option>@endforeach
</select></div>
@foreach($agents as $agent)
@php
$inventory=json_decode($agent->inventory??'[]',true);
$online=$agent->seen && $agent->seen>=now()->subSeconds(90)->toDateTimeString();
$rules=$routes->get($agent->id,collect());
@endphp
<details wire:key="agent-{{ $agent->id }}" class="card agent-row space-y-3" name="agent-inspector"
 data-filter="{{ $agent->name.' '.implode(' ',$inventory).' '.$rules->pluck('source')->join(' ').' '.$streams->only($rules->pluck('stream_id')->all())->pluck('project')->join(' ') }}"
 data-state="{{ $online?'online':($agent->seen?'offline':'pending') }}" data-queued="{{ (int)$agent->queued }}"
 x-show="revision >= 0 && $el.dataset.filter.toLowerCase().includes(query.trim().toLowerCase()) && (!state || (state==='queue' ? Number($el.dataset.queued)>0 : state===$el.dataset.state))">
<summary class="line flex-wrap gap-2"><b class="break-all grow">{{ $agent->name }}</b>
<small class="agent-meta muted">
@if($agent->reported_config)
@php($syncState=\App\AgentSettings::status($agent))
<span @class(['text-amber-500'=>$syncState!=='Applied','text-emerald-500'=>$online && $syncState==='Applied'])>Config · {{ __($online ? ($syncState==='Applied'?'Up to date':$syncState) : 'Last reported') }} · v{{ json_decode($agent->reported_config)->revision }} / v{{ \App\AgentSettings::current($agent)['revision'] }}</span> ·
@endif
{{ $agent->version??'—' }} · {{ $rules->count() }} {{ $rules->count() === 1 ? __('source') : __('sources') }} · {{ $agent->queued }} {{ $agent->queued === 1 ? __('queued log') : __('queued logs') }}</small>
<span class="state {{ $online?'resolved':'open' }}">{{ $online?__('Online'):($agent->seen?__('Offline'):__('Awaiting connection')) }}</span><flux:icon.chevron-down class="size-4"/></summary>
<p class="muted">{{ __('Last contact') }} · {{ $agent->seen?$agent->seen.' UTC':'—' }}</p>
<p class="muted wrap-anywhere">@if($agent->signing_key)Ed25519 · SHA-256 <code>{{ hash('sha256',hex2bin($agent->signing_key)) }}</code>
@if($agent->pq_key)<br>ML-DSA-65 · SHA-256 <code>{{ hash('sha256',base64_decode($agent->pq_key)) }}</code>@endif
@elseif($agent->enroll_until){{ __('Enrollment deadline') }} · {{ $agent->enroll_until }} UTC
@else{{ __('Legacy bearer. Upgrade the agent and rotate its key to enable signatures.') }}@endif</p>
<div class="vitals agent-stats">
@foreach(['Version'=>$agent->version??'—','Detected sources'=>count($inventory),'Queued logs'=>$agent->queued,'Discarded logs'=>$agent->dropped] as $label=>$value)
<div><small>{{ __($label) }}</small><strong>{{ $value }}</strong></div>
@endforeach
</div>
@include('account.collector-log',['target'=>$agent,'host'=>true])
@include('account.agent-settings')
@include('account.agent-policy')
@include('account.catalog')
@foreach($rules as $rule)
@php($destination=$streams->get($rule->stream_id))
@php($health=json_decode($rule->health??'{}',true))
<div wire:key="route-{{ $rule->id }}" class="person line flex-wrap gap-2">
<div class="grow min-w-0 break-all"><b>{{ $rule->source }}</b> → {{ $destination?->project }} / {{ $destination?->name }}
@if($rule->automated)<small class="muted"> · {{ __('Automatic association') }}</small>@endif
<p class="muted">{{ !$rule->enabled?__('Paused'):(in_array($rule->source,$inventory,true)?__('Detected'):__('Awaiting source')) }} · {{ __($health['status']??'Unknown') }}
@if(($health['probe']??0)<$rule->probe) · <span @if($online && $rule->enabled) wire:poll.5s @endif>{{ __('Diagnostic pending') }}</span> @endif</p></div>
<form data-panel-form method="post">@csrf<input type="hidden" name="agent" value="{{ $agent->id }}"><input type="hidden" name="route" value="{{ $rule->id }}">
<button name="action" value="diagnose" class="btn" @disabled(!$rule->enabled)>{{ __('Run diagnostic') }}</button></form>
<form data-panel-form method="post" class="flex flex-wrap gap-2">@csrf
<input type="hidden" name="agent" value="{{ $agent->id }}"><input type="hidden" name="route" value="{{ $rule->id }}">
<input type="hidden" name="action" value="remove">
<x-confirm :message="__('Remove this route and discard its queued logs? Sources covered by automation will be ignored.')">{{ __('Remove') }}</x-confirm>
</form>
<form data-panel-form method="post">@csrf<input type="hidden" name="agent" value="{{ $agent->id }}"><input type="hidden" name="route" value="{{ $rule->id }}">
<button class="btn" name="action" value="{{ $rule->enabled?'pause':'resume' }}">{{ $rule->enabled?__('Pause'):__('Resume') }}</button></form>
@include('account.collector-log',['target'=>$rule,'host'=>false])
</div>
@endforeach
<details><summary>{{ __('Manual route') }}</summary>
<form data-panel-form data-clear class="agent-route"  method="post">@csrf
<input type="hidden" name="agent" value="{{ $agent->id }}"><input type="hidden" name="action" value="route">
<input class="ctrl grow min-w-0" list="sources-{{ $agent->id }}" name="source" placeholder="{{ __('Source alias') }}" aria-label="{{ __('Source alias') }}" required maxlength="120">
<datalist id="sources-{{ $agent->id }}">@foreach($inventory as $alias)<option value="{{ $alias }}"></option>@endforeach</datalist>
<select class="ctrl max-w-full" name="stream_id" required aria-label="{{ __('Destination stream') }}">
<option value="">{{ __('Destination stream') }}</option>
@foreach($streams as $stream)<option value="{{ $stream->id }}">{{ $stream->project }} / {{ $stream->name }}</option>@endforeach
</select>
<button class="btn primary">{{ __('Allow source') }}</button>
</form>
</details>
<div class="agent-credentials">
<form data-panel-form class="agent-rotate" method="post">@csrf<input type="hidden" name="agent" value="{{ $agent->id }}"><input type="hidden" name="action" value="rotate">
<x-hybrid-toggle :enabled="$agent->pq_key !== null"/>
<x-confirm :message="__('Create a key and revoke the previous one?')">{{ __('Rotate') }}</x-confirm></form>
<form data-panel-form method="post">@csrf<input type="hidden" name="agent" value="{{ $agent->id }}"><input type="hidden" name="action" value="revoke">
<x-confirm :phrase="$agent->name" :message="__('Revoke this agent and all its routes? Type :name', ['name'=>$agent->name])">{{ __('Revoke agent') }}</x-confirm></form>
</div>
</details>
@endforeach
</div>
</div>
