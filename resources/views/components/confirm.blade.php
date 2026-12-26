@props(['message','phrase'=>'','action'=>null])
<span class="inline-flex max-w-full" x-data="{ typed: '' }">
<button type="button" class="btn" @click="typed=''; $refs.modal.showModal()">{{ $slot }}</button>
<dialog class="confirm-box" x-ref="modal" aria-label="{{ $message }}" @click.self="$el.close()">
<div class="space-y-5 p-6">
<strong class="block text-base">{{ $message }}</strong>
@if($phrase !== '')
<input class="ctrl w-full" name="confirmation" x-model="typed" aria-label="{{ $phrase }}" placeholder="{{ $phrase }}" autofocus @keydown.enter.prevent>
@endif
<span class="flex justify-end gap-2">
<button type="button" class="btn" @click="$refs.modal.close()">{{ __('Cancel') }}</button>
<button type="button" class="btn primary" :disabled="typed !== @js($phrase)"
 @click="$refs.modal.close(); {{ $action ?: '$el.closest(\'form\').requestSubmit()' }}">{{ __('Confirm') }}</button>
</span>
</div>
</dialog>
</span>
