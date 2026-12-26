<div class="studio" x-data="dashboardStudio()" @dashboard-tools.window="tools=$event.detail.open" :class="{'wall':full,'tools-open':tools,'tv-mode':tv,'tv-loading':tv&&!ready}" x-trap.noscroll.inert="full" @keydown.escape.window="if(full)leave()" @fullscreenchange.document="if(!document.fullscreenElement && full)leave()">
    @include('console.tv')
    <div class="search-line">
        <flux:icon.magnifying-glass class="size-5 shrink-0"/>
        <div class="relative min-w-0 flex-1" wire:key="assist-{{ $appFilter }}-{{ $source }}" x-data="queryAssist()" @click.outside="shown=false">
            <input class="w-full" aria-label="{{ __('Advanced search') }}" x-ref="query" autocomplete="off" placeholder="level:error AND status:>=500" maxlength="500" wire:model.live.debounce.400ms="search"
                role="combobox" aria-controls="query-options" :aria-expanded="shown && options.length>0"
                :aria-activedescendant="active>=0?'match-'+active:null"
                @focus="load()" @click="shown=true;update()" @keyup.left="update()" @keyup.right="update()"
                @keydown.tab="if(shown && options[active]){$event.preventDefault();accept(options[active])}" @input="shown=true;update()" @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)"
                @keydown.enter.prevent="accept(shown?options[active]:null)" @keydown.escape.stop="shown=false" @blur="shown=false">
            <div class="query-options" role="listbox" id="query-options" x-ref="matches" x-cloak x-show="shown && options.length">
                <template x-for="(opt,i) in options" :key="opt.text">
                    <button type="button" role="option" tabindex="-1" :id="'match-'+i" :aria-selected="i===active" @mousedown.prevent @click="accept(opt)">
                        <span x-text="opt.label"></span><small x-text="opt.field?':':'↵'"></small>
                    </button>
                </template>
            </div>
        </div>
        @if($search!=='')<button class="btn" wire:click="$set('search','')" aria-label="{{ __('Clear') }}">×</button>@endif
        <button class="btn" @click="panel=panel==='help'?'':'help'">{{ __('Query guide') }}</button>
    </div>
    @if(trim($search)!=='')
        <div class="query-tokens" aria-hidden="true">
        @foreach(preg_split('/\s+(?=(?:[^"]*"[^"]*")*[^"]*$)/',trim($search)) as $token)
            <code @class(['logic'=>in_array(strtoupper($token),['AND','OR','NOT'])])>@if(preg_match('/^(-?[\w.-]+)([:=~<>!]+)(.*)$/u',$token,$parts))<b>{{ $parts[1] }}</b>{{ $parts[2] }}<span>{{ $parts[3] }}</span>@else{{ $token }}@endif</code>
        @endforeach
        </div>
    @endif
    <div x-cloak x-show="panel==='recent'" class="studio-controls">
        @forelse($recentQueries as $term)
            <button type="button" class="btn font-mono break-all" data-query="{{ $term }}" @click="$wire.rememberQuery($el.dataset.query);panel=''">{{ $term }}</button>
        @empty<small class="muted">{{ __('Press Enter to remember a search for this session.') }}</small>@endforelse
        @if($recentQueries)<button class="btn" wire:click="clearRecent">{{ __('Clear history') }}</button>@endif
    </div>
    <div x-cloak x-show="panel==='templates'" class="studio-controls">
        <small class="muted w-full">{{ __('Add four widgets to this view. Results depend on the fields sent by your integration.') }}</small>
        @foreach($this::PRESETS as $name=>$fields)
        <button class="btn" @disabled(count($cards)>4) wire:click="preset('{{ $name }}')" title="{{ implode(' · ', $fields) }}">{{ $name }}</button>
        @endforeach
        @if(count($cards)>4)<small>{{ __('Make room for four widgets first.') }}</small>@endif
    </div>
    <div class="line flex-wrap">
        <div class="flex flex-wrap gap-2 items-center">
            <flux:icon.squares-plus class="cue purple"/>
            <select class="ctrl" aria-label="{{ __('Saved views') }}" wire:change="openView(Number($event.target.value))" wire:key="views-{{ $viewId }}">
                <option value="0">{{ __('Default dashboard') }}</option>
                @foreach($views as $v)<option value="{{ $v->id }}" @selected($v->id===$viewId)>{{ $v->starred?'★ ':'' }}{{ $v->name }}{{ $v->shared?' · '.__('Shared'):'' }}</option>@endforeach
            </select>
            @if($viewId && $views->firstWhere('id',$viewId))
                <button class="btn" wire:click="setHomeView" title="{{ __('Open at sign-in') }}" aria-label="{{ __('Open at sign-in') }}" aria-pressed="{{ (int)auth()->user()->home_view===$viewId?'true':'false' }}"><flux:icon.home class="size-4"/></button>
                <button class="btn" wire:click="favorite" title="{{ __('Favorite') }}" aria-pressed="{{ $views->firstWhere('id',$viewId)->starred?'true':'false' }}">{{ $views->firstWhere('id',$viewId)->starred?'★':'☆' }}</button>
            @endif
            <button class="btn" @click="panel=panel==='widget'?'':'widget'"><flux:icon.plus class="size-4"/>{{ __('Widget') }}</button>
            <button class="btn" @click="panel=panel==='save'?'':'save'"><flux:icon.bookmark class="size-4"/>{{ __('Save view') }}</button>
        </div>
        <div class="flex gap-2 flex-wrap">
            <button class="btn" @click="panel=panel==='templates'?'':'templates'">{{ __('Templates') }}</button>
            <button class="btn" @click="panel=panel==='recent'?'':'recent'">{{ __('Recent searches') }}</button>
            @if($viewId && $views->firstWhere('id',$viewId)?->shared)
                <button class="btn" @click="copyLogivelle(location.origin+'/{{ $project }}?view={{ $viewId }}', () => panel='link')">{{ __('Copy saved link') }}</button>
            @endif
            @if($viewId)<x-link class="btn" :href="($project?'/'.$project:'/').'?view='.$viewId" :title="__('Saved view link')"><flux:icon.link class="size-4"/></x-link>@endif
            <button class="btn" wire:click="$toggle('compare')" aria-pressed="{{ $compare?'true':'false' }}" @disabled($since==='')>{{ __('Compare') }}</button>
            <button class="btn" @click="panel=panel==='tv'?'':'tv'"><flux:icon.tv class="size-4"/>{{ __('TV mode') }}</button>
            <button class="btn" aria-label="{{ __('Full screen') }}" :aria-pressed="full" title="{{ __('Full screen') }}" @click="if(full){if(document.fullscreenElement)document.exitFullscreen();full=false}else{full=true;$el.closest('.studio').requestFullscreen?.().catch(()=>{})}"><flux:icon.arrows-pointing-out class="size-4"/></button>
        </div>
    </div>
    <div class="studio-controls" x-cloak x-show="panel==='tv'">
        <span>{{ __('Only starred dashboards rotate. Select a saved view and click the star to include it.') }}</span>
        @foreach($views->where('starred',1) as $fav)<span class="tech-tag">★ {{ $fav->name }}</span>@endforeach
        <button class="btn primary" @click="start()" @disabled(!$views->contains('starred',1))>{{ __('Start rotation') }}</button>
    </div>
    <div x-show="panel==='link'" x-cloak><input readonly aria-label="{{ __('Saved view link') }}" class="ctrl w-full" @focus="$el.select()" value="{{ url('/'.$project).'?view='.$viewId }}"></div>
    <form x-cloak x-show="panel==='save'" wire:submit="saveView" class="studio-controls">
        <input required maxlength="80" aria-label="{{ __('View name') }}" wire:model="viewName" class="ctrl" placeholder="{{ __('View name') }}">
        @if($current && $access==='admin')<label class="flex gap-2 items-center"><input type="checkbox" wire:model="shareView">{{ __('Share with this application') }}</label>@endif
        <button class="btn primary">{{ __('Save') }}</button>
        @if($views->firstWhere('id',$viewId)?->user_id===auth()->id())
            <button type="button" class="btn" @click="$refs.remove.showModal()">{{ __('Delete') }}</button>
            <dialog x-ref="remove" class="confirm-box" wire:ignore.self><div class="p-5 space-y-4"><h2>{{ __('Delete') }} · {{ $viewName }}</h2><div class="line"><button class="btn" type="button" @click="$refs.remove.close()">{{ __('Cancel') }}</button><button type="button" class="btn" @click="$refs.remove.close();$wire.deleteView()">{{ __('Delete') }}</button></div></div></dialog>
        @endif
        <small class="muted">{{ __('Includes filters, period and widgets. Use a new name to save a copy.') }}</small>
    </form>
    <form x-cloak x-show="panel==='widget'" x-data="{mapMode:false}" wire:submit="addCard" class="studio-controls">
        <input x-show="!mapMode" :disabled="mapMode" class="ctrl" wire:model="dimension" list="dimensions" aria-label="{{ __('Field') }}" placeholder="context.route" required>
        <datalist id="dimensions">@foreach(array_unique(array_merge(['level','stream','env','status','release','parse_state','category','tags.route','tags.method','context.reason','context.ip'],$fieldHints)) as $field)<option value="{{ $field }}"></option>@endforeach</datalist>
        <select class="ctrl" aria-label="{{ __('Widget type') }}" wire:model="chartType" @change="mapMode=['countries','heat','points','security'].includes($el.value)">
            <option value="bars">{{ __("Top values") }}</option><optgroup label="GeoIP"><option value="countries">{{ __('World map') }}</option><option value="points">{{ __('Clustered locations') }}</option><option value="heat">{{ __('Heatmap') }}</option><option value="security">{{ __('Security map · warning and above') }}</option></optgroup><option value="table">{{ __('Table') }}</option><option value="count">{{ __('Events with field') }}</option></select>
        <label class="flex gap-2 items-center"><input type="checkbox" wire:model="pinFilters">{{ __('Keep current filters and period') }}</label>
        <button class="btn primary" @disabled(count($cards)>=8)>{{ __('Add') }} · {{ count($cards) }}/8</button>
        <small class="muted">{{ __('Drag to reorder. Select a value to filter.') }}</small>
    </form>
    <div x-cloak x-show="panel==='help'" class="studio-controls">
        <span>{{ __('Click an example to try it. Drag on the histogram to zoom.') }}</span>
        @php($examples=['geo.country_code:FR','geo.asn:AS16276','level:error AND status:>=500','"connection refused" OR timeout','-env:local tags.method:POST','context.duration_ms>500','message~"login" NOT level:info'])

        @foreach($examples as $ex)<button class="btn font-mono" data-query="{{ $ex }}" @click="$wire.$set('search',$el.dataset.query)">{{ $ex }}</button>@endforeach
        <small class="muted">{{ __('Exact field match with : or =, contains with ~. AND takes priority over OR. Use context.*, tags.* or exception.* for indexed JSON fields.') }}</small>
    </div>
    @unless(\App\Explorer::valid($search))<p role="alert" class="health-warning caution">{{ __('Invalid query') }}</p>@endunless
    <div class="board" :inert="tv">
        @foreach($cards as $i=>$widget)
            <article x-data="{editing:false}" wire:key="widget-{{ $widget['key'] }}" class="data-sheet span-{{ $widget['width'] ?? ($widget['wide'] ? 4 : 2) }}" @dragover.prevent @drop.prevent="if(drag!==null)$wire.arrange(drag,'move',{{ $i }});drag=null">
                <div class="sheet-heading">
                    <b class="min-w-0 wrap-anywhere" draggable="true" @dragstart="drag={{ $i }};$event.dataTransfer.setData('text/plain',String(drag))" @dragend="drag=null"><span x-show="!tv">⠿ </span>{{ ($widget['title'] ?? '') ?: $widget['field'] }}</b>
                    <div class="flex items-center gap-2">
                        @if($i)<button aria-label="{{ __('Move earlier') }} · {{ $widget['field'] }}" title="{{ __('Move earlier') }}" wire:click="arrange({{ $i }},'move',{{ $i-1 }})">←</button>@endif
                        @if(!$loop->last)<button aria-label="{{ __('Move later') }} · {{ $widget['field'] }}" title="{{ __('Move later') }}" wire:click="arrange({{ $i }},'move',{{ $i+1 }})">→</button>@endif
                        <button aria-label="{{ __('Edit widget') }}" title="{{ __('Edit widget') }}" :aria-expanded="editing" @click="editing=!editing"><flux:icon.adjustments-horizontal class="size-4"/></button>
                        <button type="button" class="lv-grip" title="{{ __('Resize') }}" @pointerdown.prevent="$el.setPointerCapture($event.pointerId);$el.dataset.start=$event.clientX" @pointerup="let width=$el.closest('article').parentElement.clientWidth;let delta=Math.round(4*($event.clientX-Number($el.dataset.start))/width);if(delta)$wire.arrange({{ $i }},'width',Math.min(4,Math.max(1,Number($el.nextElementSibling.value)+delta)))">↔</button>
                        <select class="widget-width" aria-label="{{ __('Resize') }} · {{ $widget['field'] }}" wire:change="arrange({{ $i }},'width',Number($event.target.value))">
                            @foreach([1,2,3,4] as $span)<option value="{{ $span }}" @selected(($widget['width']??($widget['wide']?4:2))===$span)>{{ $span*25 }}%</option>@endforeach
                        </select>
                        <button title="{{ __('Pin current filters') }}" aria-label="{{ __('Pin current filters') }}" wire:click="arrange({{ $i }},'pin')"><flux:icon.bookmark class="size-4"/></button>
                        @if(isset($widget['filters']))<button title="{{ __('Follow dashboard filters') }}" aria-label="{{ __('Follow dashboard filters') }}" wire:click="arrange({{ $i }},'unpin')"><flux:icon.arrow-path class="size-4"/></button>@endif
                        <button aria-label="{{ __('Remove') }} · {{ $widget['field'] }}" title="{{ __('Remove') }}" wire:click="arrange({{ $i }},'remove')">×</button>
                    </div>
                </div>
                <form x-cloak x-show="editing && !tv" class="p-4 flex flex-wrap items-end gap-2" @submit.prevent="await $wire.customize({{ $i }},$refs.caption.value,Number($refs.rows.value)); editing=false">
                    <label class="min-w-0 flex-1 basis-40">{{ __('Widget title') }}
                        <input class="ctrl w-full" x-ref="caption" maxlength="60" placeholder="{{ $widget['field'] }}" value="{{ $widget['title'] ?? '' }}">
                    </label>
                    <label @class(['hidden'=>!in_array($widget['type'],['bars','table'])])>{{ __('Rows') }}
                        <select class="ctrl" x-ref="rows">@foreach([3,5,8,12] as $n)<option @selected(($widget['rows']??8)===$n)>{{ $n }}</option>@endforeach</select>
                    </label>
                    <button class="btn primary">{{ __('Apply') }}</button>
                    <button class="btn" type="button" wire:click="arrange({{ $i }},'duplicate')" @disabled(count($cards)>=8)>{{ __('Duplicate') }}</button>
                </form>
                @if(($widget['title'] ?? '') !== '')<small class="block px-4 pt-2 muted">{{ $widget['field'] }}</small>@endif
                <div class="p-4 space-y-2">
                    @if(isset($widget['filters']))
                    <button class="btn max-w-full" wire:click="inspectCard({{ $i }})"><span class="truncate">{{ __('Pinned') }} · {{ $widget['filters']['search'] ?: __('All events') }} · {{ $widget['filters']['since'] }}</span> <flux:icon.arrow-up-right class="inline-block size-3.5 shrink-0 align-middle" aria-hidden="true"/></button>
                    @endif
                    @if(in_array($widget['type'],['countries','heat','points','security']))
                        @include('console.map')
                    @elseif($widget['type']==='count')<strong class="text-3xl font-mono">{{ $charts[$i] }}</strong><p class="muted">{{ __('Events with field') }}</p>
                    @else
                        @forelse($charts[$i] as $entry)
                            <div class="flex gap-3 items-center min-w-0"><button class="rank min-w-0" data-tone="{{ $widget['field']==='level'?$entry->label:'' }}" data-field="{{ $widget['field'] }}" data-value="{{ $entry->label }}" @click="$wire.drill({{ $i }},$el.dataset.value)">
                                <span class="truncate">{{ $entry->label===''?'∅':$entry->label }}</span><b>{{ $entry->hits }}</b>
                                @if($widget['type']==='bars')<i style="width:{{ 100*$entry->hits/$charts[$i]->first()->hits }}%"></i>@endif
                            </button>
                            <button title="{{ __('Exclude') }}" aria-label="{{ __('Exclude') }} {{ $entry->label }}" class="muted" data-value="{{ $entry->label }}" @click="$wire.drill({{ $i }},$el.dataset.value,true)">−</button></div>
                        @empty<span class="muted">{{ __('No events') }}</span>@endforelse
                    @endif
                </div>
            </article>
        @endforeach
    </div>
    <div  :inert="tv" class="dashboard-activity mt-4 space-y-4">
        <small x-show="full" x-cloak class="muted">{{ $current?->name ?? __('Overview') }} · {{ $start }} → {{ $end }} UTC</small>
        @include('console.activity')
    </div>
</div>
