<x-preferences>
<h2>{{ __('Notifications') }}</h2>
<p>{{ __('Error alerts are grouped for five minutes. Monitor alerts are sent when a rule changes state.') }}</p>
@include('account.push')
<section class="card space-y-4">
<h2>{{ __('My channels') }}</h2>
@forelse($subscriptions as $s)
<div class="line">
<div><b>{{ $projects[$s->project_id]->name }} / {{ $s->channel }}</b>
<p class="muted">{{ $s->critical?__('Critical and above'):__('Error and above') }} · {{ __($s->result??'Not tested') }} </p>
<form action="/notifications/{{ $s->id }}/monitors" method="post">@csrf
<input type="hidden" name="monitor_alerts" value="{{ $s->monitor_alerts?0:1 }}">
<button class="btn">{{ $s->monitor_alerts?__('Disable monitor alerts'):__('Enable monitor alerts') }}</button>
</form></div>
<div class="flex gap-2"><form action="/notifications/{{ $s->id }}/test" method="post">@csrf<button class="btn">{{ __('Send test') }}</button></form>
<form action="/notifications/{{ $s->id }}" method="post">@csrf @method('DELETE')<x-confirm :message="__('Remove this channel?')">{{ __('Remove') }}</x-confirm></form></div>
</div>
@empty <p class="muted">{{ __('No personal alerts yet.') }}</p>@endforelse
</section>
@if($projects->isNotEmpty())
<form method="post" action="/notifications" class="card space-y-4" x-data="{channel:'email'}">
@csrf
<h2>{{ __('Add or replace a channel') }}</h2>
<label>Application<select class="ctrl" name="project_id">@foreach($projects as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></label>
<label>{{ __('Severity') }}<select class="ctrl" name="critical"><option value="0">{{ __('Error and above') }}</option><option value="1">{{ __('Critical and above') }}</option></select></label>
<label>{{ __('Channel') }}<select class="ctrl" x-model="channel" name="channel"><option value="email">Email · {{ auth()->user()->email }}</option><option value="telegram">Telegram</option><option value="ntfy">ntfy.sh</option></select></label>
<div><input id="include-monitors" type="checkbox" name="monitor_alerts" value="1"> <label style="display:inline" for="include-monitors">{{ __('Include monitor alerts and recoveries with monitor names') }}</label></div>
<p class="muted">{{ __('External alerts share the application name and link, never the log payload.') }}</p>
<p x-show="channel==='email'" class="muted">{{ __('Email requires configured outbound mail.') }}</p>
<div x-cloak x-show="channel==='telegram'"><p>{{ __('Activate the bot in the destination chat before sending a test.') }}</p><label>Chat ID<input class="ctrl" name="chat" :disabled="channel!=='telegram'" required></label></div>
<div x-cloak x-show="channel==='ntfy'"><p>{{ __('Use a restricted ntfy.sh topic. A token alone does not make a public topic private.') }}</p><label>{{ __('Private topic') }}<input class="ctrl" name="topic" :disabled="channel!=='ntfy'" required></label></div>
<label x-cloak x-show="channel!=='email'">{{ __('Bot or access token') }}<input class="ctrl" type="password" name="password" autocomplete="new-password" :disabled="channel==='email'" required></label>
<button class="btn primary">{{ __('Save') }}</button>
</form>
@endif
</x-preferences>
