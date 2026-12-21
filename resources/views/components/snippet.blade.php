@props(['label', 'code', 'preserve'=>false])
<div class="space-y-2 min-w-0">
<div class="line flex-wrap"><b class="break-all">{{ $label }}</b>
<button aria-label="{{ __('Copy') }} · {{ $label }}" class="btn" type="button" @click="(async () => { try { await navigator.clipboard.writeText($el.parentNode.nextElementSibling.textContent); $dispatch('toast',{message:@js(__('Copied'))}) } catch { $dispatch('toast',{message:@js(__('Select and copy the code manually.'))}) } })()">
<flux:icon.clipboard class="size-4"/>{{ __('Copy') }}</button></div>
<pre tabindex="0">{{ $preserve ? $code : trim($code) }}</pre>
</div>
