@props(['local'=>false])
@php
    $failure = $local ? null : collect(session('errors')?->getBags())->map->first()->first();
    $notice = $failure ?: session('toast') ?: ((session('saved') || session('status')) ? __('Done') : null);
@endphp
<div class="feedback" x-data="{
    text: '', failed: false, timer: null,
    show(message, failed) {
        clearTimeout(this.timer);
        this.failed = failed;
        this.text = message;
        this.timer = setTimeout(() => this.text = '', failed ? 8000 : 4000);
    },
    destroy() { clearTimeout(this.timer) }
}" @toast.window="if (document.querySelector('dialog.log-drawer[open]') === $el.closest('dialog.log-drawer')) show($event.detail.message, $event.detail.type === 'error')"
    @if(!$local && $notice) x-init="show(@js($notice), @js((bool) $failure))" @endif
    :role="failed ? 'alert' : 'status'">
    <button type="button" x-show="text" x-cloak x-transition.opacity @click="text=''" :class="{ failed }">
        <span x-show="failed"><flux:icon.exclamation-circle class="size-5"/></span>
        <span x-show="!failed"><flux:icon.check-circle class="size-5"/></span>
        <span x-text="text"></span><flux:icon.x-mark class="size-4"/>
    </button>
</div>
