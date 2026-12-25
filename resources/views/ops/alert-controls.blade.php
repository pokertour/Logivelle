<details class="card space-y-4">
    <summary><flux:icon.bell class="inline size-4 text-teal-500"/> {{ __('Incident notifications and maintenance') }} · {{ $windows->count() }}</summary>
    <form class="ops-form" x-data="{digest:{{ $policy->digest_minutes }}, delay:{{ $policy->unclaimed_minutes }}}" @submit.prevent="$wire.alertPolicy(digest,delay)">
        <label>{{ __('Group incidents for (min)') }}<input class="ctrl" type="number" required min="0" max="1440" x-model.number="digest"></label>
        <label>{{ __('Escalate unassigned incidents after (min)') }}<input class="ctrl" type="number" required min="0" max="43200" x-model.number="delay"></label>
        <button class="btn primary">{{ __('Save') }}</button>
    </form>
    <p class="muted">{{ __('Zero disables grouping or escalation. Escalation includes critical channels.') }}</p>
    <h2>{{ __('Maintenance') }} · UTC</h2>
    <p class="muted">{{ __('Pause incident deliveries and monitor checks. Logs and incident history remain available.') }}</p>
    <form class="ops-form" x-data="{source:'',start:'',end:''}" @submit.prevent="$wire.scheduleWindow(source ? Number(source) : null,start,end)">
        <label>{{ __('Stream') }}<select class="ctrl" x-model="source"><option value="">{{ __('All streams') }}</option>@foreach($streams as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></label>
        <label>{{ __('Start') }}<input class="ctrl" type="datetime-local" required x-model="start"></label>
        <label>{{ __('End') }}<input class="ctrl" type="datetime-local" required x-model="end" :min="start"></label>
        <button class="btn">{{ __('Schedule') }}</button>
    </form>
    @foreach($windows as $window)
        <div class="line flex-wrap" wire:key="maintenance-{{ $window->id }}">
            <b>{{ $streams->get($window->stream_id)?->name ?? __('All streams') }}</b>
            <span class="muted">{{ $window->starts }} → {{ $window->ends }}</span>
            <x-confirm :message="__('Cancel maintenance?')" action="$wire.cancelWindow({{ $window->id }})">{{ __('Cancel') }}</x-confirm>
        </div>
    @endforeach
</details>
