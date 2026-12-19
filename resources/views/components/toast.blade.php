<div x-data="{ text:'', timer:null, show(value) { clearTimeout(this.timer); this.text=value; this.timer=setTimeout(()=>this.text='',4000) } }"
 @toast.window="show($event.detail.message)"
 @if(session('toast') || session('saved') || session('status')) x-init="show(@js(session('toast') ?: __('Done')))" @endif
 class="feedback" role="status" aria-live="polite">
<button type="button" x-show="text" x-cloak x-transition.opacity @click="text=''">
<flux:icon.check-circle class="size-5"/><span x-text="text"></span><flux:icon.x-mark class="size-4"/>
</button>
</div>
