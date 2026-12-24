@if($m->multiplier || $m->cooldown || $m->escalate_after)
<p class="muted">{{ __('Average multiplier') }} ×{{ $m->multiplier }} · {{ __('Escalate after (min)') }} {{ $m->escalate_after }} · {{ __('Notification cooldown (min)') }} {{ $m->cooldown }}</p>
@endif
@if($m->mute_until && $m->mute_until>now()->toDateTimeString())
<p class="text-amber-500">{{ __('Maintenance') }} · {{ $m->mute_from }} → {{ $m->mute_until }} UTC</p>
@endif
<div class="flex flex-wrap gap-3 mt-2">
@if($canManage)
<details class="rule-options" x-data="{factor:{{ $m->multiplier }},delay:{{ $m->escalate_after }},quiet:{{ $m->cooldown }}}">
    <summary>{{ __('Thresholds and notifications') }}</summary>
    <form class="ops-form mt-3" @submit.prevent="$wire.updatePolicy({{ $m->id }},factor,delay,quiet)">
        @if($m->kind==='count' && !$m->geo_group)
            <label>{{ __('Average multiplier') }}<input type="number" class="ctrl" min="0" max="100" required x-model.number="factor"></label>
        @endif
        <label>{{ __('Escalate after (min)') }}<input type="number" class="ctrl" min="0" max="43200" required x-model.number="delay"></label>
        <label>{{ __('Notification cooldown (min)') }}<input type="number" class="ctrl" min="0" max="43200" required x-model.number="quiet"></label>
        <button class="btn">{{ __('Save') }}</button>
    </form>
</details>
<details class="rule-options" x-data="{}">
    <summary>{{ __('Maintenance') }}</summary>
    <form class="ops-form mt-3" @submit.prevent="$wire.maintenance({{ $m->id }},$refs.start.value,$refs.end.value)">
        <label>{{ __('From') }} UTC<input class="ctrl" type="datetime-local" x-ref="start" required></label>
        <label>{{ __('To') }} UTC<input class="ctrl" type="datetime-local" x-ref="end" required></label>
        <button class="btn">{{ __('Schedule') }}</button>
        @if($m->mute_until)<button type="button" class="btn" wire:click="maintenance({{ $m->id }})">{{ __('Cancel maintenance') }}</button>@endif
    </form>
</details>
@endif
<details class="rule-options">
    <summary>{{ __('Alert history') }}</summary>
    @forelse(json_decode($m->transitions ?? '[]',true) as $entry)
        <div class="pattern-row">
            <b>{{ __($entry['action']) }}</b> · {{ $entry['utc'] }} UTC
            @if($entry['limited']) · {{ __('Notification suppressed') }} @endif
            <p class="muted">
            @if(isset($entry['count']))
                {{ $entry['country'] ?? '' }} {{ __('Events') }} {{ $entry['count'] }} / {{ __('Threshold') }} {{ $entry['threshold'] }}
                @isset($entry['baseline']) · {{ __('Average') }} {{ $entry['baseline'] }} @endisset
            @else
                {{ __('Last signal') }} {{ $entry['last_signal'] ?? '—' }} {{ $entry['failed']?__('Failed'):'' }}
            @endif
            </p>
        </div>
    @empty<p class="muted">{{ __('No changes') }}</p>@endforelse
</details>
</div>
