@if($canManage && $streams->count())
@include('ops.alert-controls')
<section class="card space-y-4"><h2><flux:icon.plus-circle class="cue green"/>{{ __('New monitor') }}</h2>
<form x-data="{dirty:false}" @input="dirty=true" wire:submit="addMonitor"  class="ops-form">
<label>{{ __('Name') }}<input class="ctrl" maxlength="60" wire:model="name" required></label>
<label>{{ __('Stream') }}<select class="ctrl" wire:model="stream" required><option value="">—</option>
@foreach($streams as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></label>
<label>{{ __('Condition') }}<select class="ctrl" wire:model.live="kind">
<option value="count">{{ __('Event threshold') }}</option><option value="silence">{{ __('No incoming logs') }}</option><option value="heartbeat">{{ __('Missing heartbeat') }}</option><option value="cron">{{ __('Cron job') }}</option>
</select></label>
<label>{{ $kind==='count'?__('Window in minutes'):__('Maximum gap in minutes') }}<input type="number" class="ctrl" min="1" max="43200" required wire:model="minutes"></label>
@if($kind==='count')
<label>{{ __('At least this many events') }}<input class="ctrl" type="number" min="1" max="10000000" required wire:model="threshold"></label>
<label>{{ __('Minimum level') }}<select class="ctrl" wire:model="level">@foreach(['debug','info','notice','warning','error','critical','alert','emergency'] as $severity)<option>{{ $severity }}</option>@endforeach</select></label>
<label>{{ __('Advanced search') }}<input class="ctrl" wire:model="geoQuery" maxlength="500" placeholder="-geo.country_code:FR"></label>
@error('geoQuery')<p role="alert">{{ $message }}</p>@enderror
<label>{{ __('Count events') }}<select class="ctrl" wire:model.live="geoGroup"><option value="">{{ __('All events') }}</option><option value="country">{{ __('Per country') }}</option><option value="new">{{ __('Per country unseen in the preceding 30 days') }}</option></select></label>
<label>{{ __('Environment') }}<input class="ctrl" placeholder="{{ __('All environments') }}" wire:model="environment" maxlength="80"></label>
@include('ops.conditions')
@endif
@include('ops.policy')
@if(in_array($kind,['count','silence']))
<button type="button" class="btn" @click="dirty=false" wire:click="addMonitor(true)" wire:loading.attr="disabled">{{ __('Simulate') }}</button>
@endif
<button class="btn primary">{{ __('Create') }}</button>
@if($simulation)
<div class="col-span-full muted" role="status" x-show="!dirty">
    {{ __('Current window') }} · {{ $simulation[0]?__('Would trigger'):__('Would not trigger') }} ·
    {{ isset($simulation[1]['count']) ? $simulation[1]['count'].' / '.$simulation[1]['threshold'].' '.($simulation[1]['country']??'') : ($simulation[1]['last_signal']??'—') }}
</div>
@endif
</form>
@if(in_array($kind,['heartbeat','cron']))
<p class="muted">{{ __('Send the stream key as a Bearer token. Allow extra time for scheduling delays.') }}</p>
<pre>POST /api/v1/{{ $kind==='cron'?'checkins':'heartbeat' }}
@if($kind==='cron'){{ json_encode(['name'=>$name ?: 'nightly','result'=>'ok']) }}@endif</pre>
@endif
</section>
@endif
<p class="muted">{{ __('Checked every minute. Enable monitor alerts on your personal channels.') }} <x-link href="/notifications">{{ __('Notifications') }} →</x-link></p>
<section class="card space-y-4" wire:poll.visible.60s>
<h2><flux:icon.heart class="cue green"/>{{ __('Monitors & rules') }} · {{ count($monitors) }}</h2>
@forelse($monitors as $m)
<div class="person line flex-wrap" wire:key="monitor-{{ $m->id }}">
<div><b>{{ $m->name }}</b> · {{ $streams[$m->stream_id]->name }}
<p class="muted">
@if($m->kind==='count')
{{ $m->geo_query }} {{ $m->geo_group==='new'?__('Per country unseen in the preceding 30 days'):($m->geo_group?__('Per country'):'') }} ≥ {{ $m->threshold }} · {{ $m->level }}+ · {{ $m->environment ?: '*' }} · {{ $m->minutes }} min
@elseif($m->kind==='silence')
{{ __('No incoming logs') }} · {{ $m->minutes }} min
@else
{{ $m->kind==='cron'?'Cron':'Heartbeat' }} · {{ $m->minutes }} min · {{ __('Last signal') }} {{ ($m->kind==='cron'?$m->last_ping:$streams[$m->stream_id]->heartbeat) ?: '—' }}
@endif
</p>
@include('ops.history')
</div>
<div class="flex items-center flex-wrap gap-3">
<span class="state {{ $m->firing?'open':'resolved' }}">{{ $m->firing?__('Triggered'):__('Monitoring') }}</span>
<small>{{ $m->changed_at }}</small>
@if($canManage)<x-confirm :message="__('Remove monitor?')" action="$wire.removeMonitor({{ $m->id }})">{{ __('Remove') }}</x-confirm>@endif
</div></div>
@empty<p class="muted">{{ __('No monitors configured.') }}</p>@endforelse
</section>
