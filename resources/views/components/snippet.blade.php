@props(['label', 'code', 'preserve'=>false])
<div class="space-y-2 min-w-0">
<div class="line flex-wrap"><b class="break-all">{{ $label }}</b>
<button aria-label="{{ __('Copy') }} · {{ $label }}" class="btn" type="button" @click="copyLogivelle($el.parentNode.nextElementSibling.textContent)">
<flux:icon.clipboard class="size-4"/>{{ __('Copy') }}</button></div>
<pre tabindex="0">{{ $preserve ? $code : trim($code) }}</pre>
</div>
