@if($mode==='issues' && $current && in_array($access,['admin','developer'],true))
<div class="flex justify-end px-3 py-2">
    <button class="btn" wire:click="previewResolution" wire:loading.attr="disabled" wire:target="previewResolution">
        <flux:icon.check-circle class="size-4 green"/>{{ __('Resolve all') }}
    </button>
    @if($resolution)
    <dialog class="confirm-box" wire:ignore.self x-data="{scope:'filtered'}" x-init="$nextTick(()=>$el.showModal())" @cancel.prevent="$wire.cancelResolution()" aria-labelledby="resolve-title">
        <div class="p-5 space-y-4">
            <h2 id="resolve-title">{{ __('Resolve incidents') }} · {{ $current->name }}</h2>
            @foreach(['filtered'=>__('Current filters · all pages'),'all'=>__('Entire application · all time')] as $option=>$label)
            <label class="flex gap-2 items-center cursor-pointer">
                <input type="radio" name="resolutionScope" x-model="scope" value="{{ $option }}">
                <span class="grow">{{ $label }}</span><strong class="green">{{ $resolution[$option]['count'] }}</strong>
            </label>
            @endforeach
            <p class="muted">{{ __('Includes open, in-progress and next-release incidents. Ignored incidents and logs are preserved. A new occurrence can reopen an incident.') }}</p>
            <div class="flex flex-wrap gap-2 justify-end">
                <button class="btn" autofocus wire:click="cancelResolution">{{ __('Cancel') }}</button>
                <button class="btn primary" wire:loading.attr="disabled" :disabled="!(scope==='all' ? {{ $resolution['all']['count'] }} : {{ $resolution['filtered']['count'] }})" @click="$wire.resolveMany(scope)">
                    {{ __('Resolve') }} · <span x-text="scope==='all' ? {{ $resolution['all']['count'] }} : {{ $resolution['filtered']['count'] }}"></span>
                </button>
            </div>
        </div>
    </dialog>
    @endif
</div>
@endif
