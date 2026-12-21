<div class="studio" x-data="{panel:'',drag:null,full:false}" :class="{'wall':full}" @keydown.escape.window="full=false" @fullscreenchange.document="if(!document.fullscreenElement)full=false">
    <div class="search-line">
        <flux:icon.magnifying-glass class="size-5 shrink-0"/>
        <input aria-label="{{ __('Advanced search') }}" list="search-examples" autocomplete="off" placeholder="{{ __('Search messages…') }}   level:error AND status:>=500" maxlength="500" wire:model.live.debounce.400ms="search">
        @if($search!=='')<button class="btn" wire:click="$set('search','')" aria-label="{{ __('Clear') }}">×</button>@endif
        <button class="btn" @click="panel=panel==='help'?'':'help'">{{ __('Query guide') }}</button>
    </div>
    <div class="line flex-wrap">
        <div class="flex flex-wrap gap-2 items-center">
            <flux:icon.squares-plus class="cue purple"/>
            <select class="ctrl" aria-label="{{ __('Saved views') }}" wire:change="openView(Number($event.target.value))" wire:key="views-{{ $viewId }}">
                <option value="0">{{ __('Default dashboard') }}</option>
                @foreach($views as $v)<option value="{{ $v->id }}" @selected($v->id===$viewId)>{{ $v->name }}{{ $v->shared?' · '.__('Shared'):'' }}</option>@endforeach
            </select>
            <button class="btn" @click="panel=panel==='widget'?'':'widget'"><flux:icon.plus class="size-4"/>{{ __('Widget') }}</button>
            <button class="btn" @click="panel=panel==='save'?'':'save'"><flux:icon.bookmark class="size-4"/>{{ __('Save view') }}</button>
        </div>
        <div class="flex gap-2">
            @if($viewId)<x-link class="btn" :href="($project?'/'.$project:'/').'?view='.$viewId" :title="__('Saved view link')"><flux:icon.link class="size-4"/></x-link>@endif
            <button class="btn" title="{{ __('Full screen') }}" @click="if(full){if(document.fullscreenElement)document.exitFullscreen();full=false}else{full=true;$el.closest('.studio').requestFullscreen?.().catch(()=>{})}"><flux:icon.arrows-pointing-out class="size-4"/></button>
        </div>
    </div>
    <form x-cloak x-show="panel==='save'" wire:submit="saveView" class="studio-controls">
        <input required maxlength="80" wire:model="viewName" class="ctrl" placeholder="{{ __('View name') }}">
        @if($current && $access==='admin')<label class="flex gap-2 items-center"><input type="checkbox" wire:model="shareView">{{ __('Share with this application') }}</label>@endif
        <button class="btn primary">{{ __('Save') }}</button>
        @if($views->firstWhere('id',$viewId)?->user_id===auth()->id())
            <button type="button" class="btn" @click="$refs.remove.showModal()">{{ __('Delete') }}</button>
            <dialog x-ref="remove" class="confirm-box" wire:ignore.self><div class="p-5 space-y-4"><h2>{{ __('Delete') }} · {{ $viewName }}</h2><div class="line"><button class="btn" type="button" @click="$refs.remove.close()">{{ __('Cancel') }}</button><button type="button" class="btn" @click="$refs.remove.close();$wire.deleteView()">{{ __('Delete') }}</button></div></div></dialog>
        @endif
        <small class="muted">{{ __('Includes filters, period and widgets. Use a new name to save a copy.') }}</small>
    </form>
    <form x-cloak x-show="panel==='widget'" wire:submit="addCard" class="studio-controls">
        <input class="ctrl" wire:model="dimension" list="dimensions" aria-label="{{ __('Field') }}" placeholder="context.route" required>
        <datalist id="dimensions">@foreach(array_unique(array_merge(['level','stream','env','status','release','parse_state','category','tags.route','tags.method','context.reason','context.ip'],$fieldHints)) as $field)<option value="{{ $field }}"></option>@endforeach</datalist>
        <select class="ctrl" wire:model="chartType"><option value="bars">{{ __('Top values') }}</option><option value="table">{{ __('Table') }}</option><option value="count">{{ __('Events with field') }}</option></select>
        <button class="btn primary" @disabled(count($cards)>=8)>{{ __('Add') }} · {{ count($cards) }}/8</button>
        <small class="muted">{{ __('Drag to reorder. Select a value to filter.') }}</small>
    </form>
    <div x-cloak x-show="panel==='help'" class="studio-controls">
        <span>{{ __('Click an example to try it. Drag on the histogram to zoom.') }}</span>
        @php($examples=['level:error AND status:>=500','"connection refused" OR timeout','-env:local tags.method:POST','context.duration_ms>500','message~"login" NOT level:info'])

        <datalist id="search-examples">@foreach($fieldHints as $hint)<option value="{{ $hint }}:"></option>@endforeach
        @foreach($examples as $ex)<option value="{{ $ex }}"></option>@endforeach</datalist>
        @foreach($examples as $ex)<button class="btn font-mono" data-query="{{ $ex }}" @click="$wire.$set('search',$el.dataset.query)">{{ $ex }}</button>@endforeach
        <small class="muted">{{ __('Exact field match with : or =, contains with ~. AND takes priority over OR. Use context.*, tags.* or exception.* for indexed JSON fields.') }}</small>
    </div>
    @unless(\App\Explorer::valid($search))<p role="alert" class="health-warning caution">{{ __('Invalid query') }}</p>@endunless
    <div class="board">
        @foreach($cards as $i=>$widget)
            <article wire:key="widget-{{ $widget['key'] }}" @class(['data-sheet','wide'=>$widget['wide']]) @dragover.prevent @drop.prevent="if(drag!==null)$wire.arrange(drag,'move',{{ $i }});drag=null">
                <div class="sheet-heading">
                    <b draggable="true" @dragstart="drag={{ $i }};$event.dataTransfer.setData('text/plain',String(drag))" @dragend="drag=null">⠿ {{ $widget['field'] }}</b>
                    <div class="flex items-center gap-2">
                        @if($i)<button title="{{ __('Move earlier') }}" wire:click="arrange({{ $i }},'move',{{ $i-1 }})">←</button>@endif
                        @if(!$loop->last)<button title="{{ __('Move later') }}" wire:click="arrange({{ $i }},'move',{{ $i+1 }})">→</button>@endif
                        <button title="{{ __('Resize') }}" wire:click="arrange({{ $i }},'resize')">↔</button>
                        <button title="{{ __('Remove') }}" wire:click="arrange({{ $i }},'remove')">×</button>
                    </div>
                </div>
                <div class="p-4 space-y-2">
                    @if($widget['type']==='count')<strong class="text-3xl font-mono">{{ $charts[$i] }}</strong><p class="muted">{{ __('Events with field') }}</p>
                    @else
                        @forelse($charts[$i] as $entry)
                            <button class="rank" data-field="{{ $widget['field'] }}" data-value="{{ $entry->label }}" @click="$wire.refine($el.dataset.field,$el.dataset.value)">
                                <span class="truncate">{{ $entry->label===''?'∅':$entry->label }}</span><b>{{ $entry->hits }}</b>
                                @if($widget['type']==='bars')<i style="width:{{ 100*$entry->hits/$charts[$i]->first()->hits }}%"></i>@endif
                            </button>
                        @empty<span class="muted">{{ __('No events') }}</span>@endforelse
                    @endif
                </div>
            </article>
        @endforeach
    </div>
    <div class="mt-4 space-y-4">
        <small x-show="full" x-cloak class="muted">{{ $current?->name ?? __('Overview') }} · {{ $start }} → {{ $end }} UTC</small>
        @include('console.activity')
    </div>
</div>
