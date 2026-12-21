@php
    [$begin,$finish]=$this->windowBounds();
    $format='Y-m-d\TH:i:s';
    $ranges=[''=>__('All time'),'today'=>__('Today'),'yesterday'=>__('Yesterday')];
@endphp
<div x-data="{}" class="period-picker flex flex-wrap gap-2 items-center">
    @if($begin)<button class="btn" aria-label="{{ __('Previous period') }}" wire:click="shiftPeriod(-1)">←</button>@endif
    <select class="ctrl" aria-label="{{ __('Period') }}" wire:change="period($event.target.value)" wire:key="period-{{ $since }}">
        @foreach($ranges as $value=>$label)<option value="{{ $value }}" @selected($since===$value)>{{ $label }}</option>@endforeach
        @foreach($this::WINDOWS as $value=>$minutes)<option value="{{ $value }}" @selected($since===$value)>{{ __('Last :range',['range'=>str_replace(['m','h','d'],[' min',' h',__(' d')],$value)]) }}</option>@endforeach
        @if($since==='custom')<option selected disabled>{{ __('Custom period') }}</option>@endif
    </select>
    @if($begin)<button class="btn" aria-label="{{ __('Next period') }}" wire:click="shiftPeriod(1)">→</button>@endif
    <button class="btn" @click="$refs.range.showModal()"><flux:icon.calendar-days class="size-4"/>{{ __('Custom period') }}</button>
    <dialog aria-label="{{ __('Custom period') }} UTC" class="confirm-box" x-ref="range" wire:ignore.self>
        <form class="space-y-4 p-5" @submit.prevent="if ($refs.until.value > $refs.from.value) { $wire.period('custom', $refs.from.value.substring(0,19).padEnd(19,':00'), $refs.until.value.substring(0,19).padEnd(19,':00')); $refs.range.close() } else { $dispatch('toast',{type:'error',message:@js(__('End must follow start.'))}) }">
            <h2><flux:icon.calendar class="cue blue"/>{{ __('Custom period') }} · UTC</h2>
            <label class="block">{{ __('From') }}<input class="ctrl w-full" type="datetime-local" required step="1" x-ref="from" value="{{ ($begin??$finish->subDay())->format($format) }}"></label>
            <label class="block">{{ __('To') }}<input class="ctrl w-full" type="datetime-local" required step="1" x-ref="until" value="{{ $finish->format($format) }}"></label>
            <div class="line"><button type="button" class="btn" @click="$refs.range.close()">{{ __('Cancel') }}</button><button class="btn primary">{{ __('Apply') }}</button></div>
        </form>
    </dialog>
    @if($begin)<small class="muted">{{ $begin->format('Y-m-d H:i:s') }} → {{ $finish->format('Y-m-d H:i:s') }} UTC</small>@endif
</div>
@if($fieldName !== '')
<button type="button" class="btn break-all" wire:click="filterField" title="{{ __('Remove') }}">{{ $fieldName }} = {{ $fieldValue }} ×</button>
@endif
