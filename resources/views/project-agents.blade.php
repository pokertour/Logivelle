<div data-panel class="content space-y-4">
<div class="line flex-wrap"><h1><flux:icon.server class="cue green"/>{{ DB::table('projects')->where('id',$project)->value('name') }} / Agents · {{ $agents->count() }}</h1><button type="button" class="btn" wire:click="$refresh" wire:loading.attr="disabled">{{ __('Refresh') }}</button></div>
<p class="muted">{{ __('Latest version') }} · {{ $latest??'—' }} · {{ __('Actions run on the next sync.') }}</p>
@forelse($agents as $agent)
@php($online=$agent->seen&&$agent->seen>=now()->subSeconds(90)->toDateTimeString())
<section wire:key="host-{{ $agent->id }}" class="card space-y-4 p-5">
<div class="line flex-wrap gap-2"><h2>{{ $agent->name }} · {{ $agent->version??'—' }}</h2>
<span class="state {{ $online?'resolved':'open' }}">{{ $online?__('Online'):__('Offline') }}</span></div>
<p class="muted">{{ __('Last contact') }} · {{ $agent->seen??'—' }} UTC</p>
@foreach($rules[$agent->id] as $rule)
@php($health=json_decode($rule->health??'{}',true))
<div wire:key="source-{{ $rule->id }}" class="person space-y-3">
<div class="line flex-wrap"><b class="break-all">{{ $rule->source }} → {{ $streams[$rule->stream_id]??'—' }}</b>
<span>{{ !$rule->enabled?__('Paused'):__('Enabled') }}</span></div>
@if($role!=='reader')
@include('account.collector-log',['target'=>$rule,'host'=>false])
<div class="vitals">
@foreach(['Collector'=>__($health['status']??'Unknown'),'Queued logs'=>$health['queued']??'—','Last delivery'=>!empty($health['sent'])?gmdate('Y-m-d H:i:s',$health['sent']).' UTC':'—'] as $label=>$value)
<div><small>{{ __($label) }}</small><strong>{{ $value }}</strong></div>
@endforeach
</div>
@if(($health['probe']??0)<$rule->probe)<p @if($online && $rule->enabled) wire:poll.5s @endif>{{ __('Diagnostic pending') }}</p>@endif
@if(version_compare($agent->version??'0','0.3.0','>='))
<form data-panel-form method="post" class="flex flex-wrap gap-2">@csrf
<input type="hidden" name="agent" value="{{ $agent->id }}"><input type="hidden" name="route" value="{{ $rule->id }}">
<button name="action" value="diagnose" class="btn">{{ __('Run diagnostic') }}</button>
<button name="action" value="reload" class="btn">{{ __('Restart collector') }}</button>
@if(auth()->user()->admin)
<button name="action" class="btn" value="{{ $rule->enabled?'pause':'resume' }}">{{ $rule->enabled?__('Pause'):__('Resume') }}</button>
@endif
</form>
@else
<p class="muted">{{ __('Install Agent 0.3.0 or later for diagnostics and restarts.') }}</p>
@endif
@if(auth()->user()->admin)
<form data-panel-form method="post" class="flex flex-wrap gap-2">@csrf
<input type="hidden" name="agent" value="{{ $agent->id }}"><input type="hidden" name="route" value="{{ $rule->id }}"><input type="hidden" name="action" value="move">
<select class="ctrl" name="stream" aria-label="{{ __('Destination stream') }}">
@foreach($streams as $id=>$name)<option value="{{ $id }}" @selected($id===$rule->stream_id)>{{ $name }}</option>@endforeach
</select>
<x-confirm :message="__('Send queued and future logs to the selected stream?')">{{ __('Change destination') }}</x-confirm>
</form>
@endif
@endif
</div>
@endforeach
@if($role==='admin'&&\App\Fleet::dedicated($agent,$project)&&version_compare($agent->version??'0','0.3.0','>='))
<form data-panel-form method="post">@csrf<input type="hidden" name="agent" value="{{ $agent->id }}"><input type="hidden" name="action" value="restart">
<x-confirm :message="__('Restart all collectors on this dedicated agent?')">{{ __('Restart agent') }}</x-confirm></form>
@endif
</section>
@empty<p class="card p-5">{{ __('No agents assigned') }}</p>@endforelse
</div>
