@props(['local'=>false])
@php
    $failure = $local ? null : collect(session('errors')?->getBags())->map->first()->first();
    $notice = $failure ?: session('toast') ?: ((session('saved') || session('status')) ? __('Done') : null);
@endphp
<div class="feedback" x-data="{
    items: [], serial:0,
    show(message, failed) {
        const id=++this.serial
        this.items=[...this.items.slice(-3),{id,message,failed}]
        setTimeout(()=>this.remove(id),failed?8000:4000)
    },
    remove(id){this.items=this.items.filter(item=>item.id!==id)}
}" @toast.window="if (document.querySelector('dialog.log-drawer[open]') === $el.closest('dialog.log-drawer')) show($event.detail.message, $event.detail.type === 'error')"
    @if(!$local && $notice) x-init="show(@js($notice), @js((bool) $failure))" @endif
    aria-live="polite">
    <template x-for="item in items" :key="item.id">
        <button type="button" @click="remove(item.id)" :class="{ failed:item.failed }" :role="item.failed?'alert':'status'">
            <span x-show="item.failed"><flux:icon.exclamation-circle class="size-5"/></span>
            <span x-show="!item.failed"><flux:icon.check-circle class="size-5"/></span>
            <span x-text="item.message"></span><flux:icon.x-mark class="size-4"/>
        </button>
    </template>
</div>
