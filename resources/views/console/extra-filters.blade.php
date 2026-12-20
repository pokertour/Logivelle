<select class="ctrl" aria-label="{{ __('Parsing') }}" wire:model.live="parseState">
<option value="">{{ __('All formats') }}</option>
@foreach(['matched'=>'Matched','unmatched'=>'Unmatched','native'=>'Native JSON'] as $value=>$label)<option value="{{ $value }}">{{ __($label) }}</option>@endforeach
</select>
<input class="ctrl w-28" type="number" min="100" max="599" placeholder="HTTP 500" aria-label="HTTP" wire:model.live.debounce.300ms="httpCode">
<input class="ctrl w-36" placeholder="{{ __('Release') }}" aria-label="{{ __('Release') }}" wire:model.live.debounce.300ms="releaseFilter">
