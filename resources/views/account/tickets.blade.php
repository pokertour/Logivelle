<div class="space-y-4" data-panel>
<section class="card space-y-4">
<h2><flux:icon.ticket class="cue blue"/>{{ __('Ticket connectors') }}</h2>
<p class="muted">{{ __('Only the incident number, severity and internal link are sent. Check the visibility of the destination first.') }}</p>
@foreach($connectors as $connector)
<div class="line flex-wrap"><b>{{ $projects[$connector->project_id] }} · {{ \App\Tickets::DRIVERS[$connector->driver] }}</b>
<form data-panel-form method="post" action="/admin/tickets/{{ $connector->id }}">@csrf @method('DELETE')
<x-confirm :message="__('Remove connector?')">{{ __('Remove') }}</x-confirm>
</form></div>
@endforeach
</section>
@if($projects->count())
<form data-panel-form class="card space-y-4" method="post" action="/admin/tickets" x-data="{driver:'github'}">@csrf
<h2><flux:icon.link class="cue green"/>{{ __('Add or replace a connector') }}</h2>
<label>Application<select class="ctrl" name="project_id">@foreach($projects as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
<label>{{ __('Provider') }}<select class="ctrl" name="driver" x-model="driver" @change="$refs.endpoint.value=''">@foreach(\App\Tickets::DRIVERS as $key=>$name)<option value="{{ $key }}">{{ $name }}</option>@endforeach</select></label>
<label>URL<select class="ctrl" name="base" x-ref="endpoint" required>
<option value="">—</option>
@foreach($endpoints as $endpoint)<option>{{ $endpoint }}</option>@endforeach</select></label>
<p class="muted">{{ __('Allow trusted HTTPS endpoints on the server with LOGIVELLE_TICKET_ENDPOINTS.') }}</p>
<label x-show="['github','gitlab'].includes(driver)">{{ __('Repository or project') }}
<input class="ctrl" name="target" placeholder="group/project" :disabled="!['github','gitlab'].includes(driver)" required></label>
<div x-show="driver==='itop'" class="space-y-3">
@foreach(['org_id','caller_id'] as $field)
<label>{{ $field }}<input class="ctrl" name="{{ $field }}" min="1" type="number" :disabled="driver!=='itop'" required></label>
@endforeach</div>
<label x-show="driver==='glpi'">App-Token<input class="ctrl" type="password" name="app_token" autocomplete="new-password" :disabled="driver!=='glpi'" required></label>
<label>{{ __('Access token') }}<input class="ctrl" type="password" name="token" autocomplete="new-password" required></label>
<button class="btn primary">{{ __('Save') }}</button>
</form>
@endif
</div>
