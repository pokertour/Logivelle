<div class="quick-find" x-data="{ launch(){ if (document.querySelector('dialog[open]')) return; this.$refs.box.showModal();this.$refs.input.focus();this.$wire.opened=true } }"
    @keydown.window="if(($event.ctrlKey||$event.metaKey)&&$event.key.toLowerCase()==='k'){$event.preventDefault();launch()}">
    <button class="btn" aria-label="{{ __('Quick search') }}" @click="launch()"><flux:icon.magnifying-glass class="size-4"/><kbd class="hidden lg:inline">Ctrl K</kbd></button>
    <dialog wire:ignore.self x-ref="box" class="quick-box" aria-label="{{ __('Quick search') }}" @click.self="$el.close()" @close="$wire.term='';$wire.opened=false">
        <div class="space-y-3 p-4">
            <div class="line"><flux:icon.magnifying-glass class="size-5 shrink-0"/>
                <input class="ctrl grow min-w-0" x-ref="input" wire:model.live.debounce.180ms="term" placeholder="{{ __('Pages, applications, dashboards or logs') }}" maxlength="500" @keydown.down.prevent="$refs.results.querySelector('a,button')?.focus()" @keydown.enter.prevent="if ($el.value.trim()) $wire.searchLogs(); else $refs.results.querySelector('a')?.click()">
                <button class="btn" @click="$refs.box.close()" aria-label="{{ __('Close') }}"><flux:icon.x-mark class="size-4"/></button>
            </div>
            <div class="quick-results" x-ref="results" @keydown.down.prevent="let row=$event.target.closest('.quick-row');row?.nextElementSibling?.querySelector('a,button')?.focus()" @keydown.up.prevent="let row=$event.target.closest('.quick-row');(row?.previousElementSibling?.querySelector('a,button')||$refs.input).focus()">
                @foreach($links as $path=>$label)
                    <div class="quick-row" wire:key="quick-{{ md5($path) }}">
                        <x-link class="nav grow min-w-0 wrap-anywhere" :href="$path" @click="$refs.box.close()">{{ $label }}</x-link>
                        <button class="btn" aria-label="{{ __('Pin shortcut') }}" aria-pressed="{{ in_array($path,$pins,true)?'true':'false' }}" wire:click="pin('{{ $path }}')">{{ in_array($path,$pins,true)?'★':'☆' }}</button>
                    </div>
                @endforeach
                @if($opened && !trim($term))
                @foreach(array_slice(session('explorer.'.auth()->id().'.global',[]),0,4) as $recent)
                <div class="quick-row"><button class="nav truncate" data-query="{{ $recent }}" @click="$wire.term=$el.dataset.query;$wire.searchLogs()">↻ {{ $recent }}</button></div>
                @endforeach
                @endif
                @if(trim($term)!=='')<div class="quick-row"><button class="btn primary grow" wire:click="searchLogs">{{ __('Search all accessible logs') }} →</button></div>@endif
            </div>
            <p class="muted">{{ __('Star a shortcut to keep it at the top. Up to 12 shortcuts.') }}</p>
        </div>
    </dialog>
</div>
