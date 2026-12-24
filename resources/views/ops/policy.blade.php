<details class="col-span-full rule-options">
    <summary>{{ __('Thresholds and notifications') }}</summary>
    <div class="ops-form mt-3">
        @if($kind==='count' && !$geoGroup)
            <label>{{ __('Average multiplier') }}<input type="number" class="ctrl" required min="0" max="100" wire:model="multiplier"></label>
        @endif
        <label>{{ __('Escalate after (min)') }}<input type="number" class="ctrl" required min="0" max="43200" wire:model="escalation"></label>
        <label>{{ __('Notification cooldown (min)') }}<input type="number" class="ctrl" required min="0" max="43200" wire:model="cooldown"></label>
    </div>
    <p class="muted mt-2">{{ __('Zero disables each option. Escalation includes critical channels once per alert.') }}</p>
    @if($kind==='count' && !$geoGroup)<p class="muted">{{ __('The threshold is the higher of the minimum count and the previous six windows’ average times the multiplier.') }}</p>@endif
</details>
