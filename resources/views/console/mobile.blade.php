@php
    $activeCount=count(array_filter([$search,$appFilter,$source,$env,$level,$status,$parseState,$httpCode,$releaseFilter,$fieldName],fn($v)=>$v!==''));
    $options=[''=>__('All time'),'today'=>__('Today'),'yesterday'=>__('Yesterday')];
    foreach($this::WINDOWS as $code=>$minutes) $options[$code]=__('Last :range',['range'=>str_replace(['m','h','d'],[' min',' h',__(' d')],$code)]);
    [$left,$right]=$this->windowBounds();
    $lists=[
        'appFilter'=>[__('All applications'), $projects->pluck('name','id')],
        'source'=>[__('All streams'), $streams->mapWithKeys(fn($s)=>[$s->id=>($current?'':$projects->firstWhere('id',$s->project_id)->name.' / ').$s->name])],
        'level'=>[__('Levels'),collect(explode(' ','debug info notice warning error critical alert emergency'))->mapWithKeys(fn($v)=>[$v=>$v])],
        'status'=>[__('Statuses'),$states],
        'parseState'=>[__('All formats'),['matched'=>__('Matched'),'unmatched'=>__('Unmatched'),'native'=>__('Native JSON')]],
    ];
    if($current) unset($lists['appFilter']);
    if($mode!=='issues') unset($lists['status']);
@endphp
<div class="compact-dashboard" x-data="{draft:{},invalid:false,startY:null, tools:false,
    openFilters(){
        this.invalid=false
        this.draft={country:'',asn:'',field:'',value:'',removeField:false}
        for(const k of ['search','source','appFilter','level','env','parseState','releaseFilter','httpCode','status']) this.draft[k]=this.$wire[k]
        this.$nextTick(()=>this.$refs.filters.showModal())
    }
}">
    <button class="btn" @click="$refs.times.showModal()" aria-haspopup="dialog"><flux:icon.clock class="size-4"/>{{ $options[$since]??__('Custom period') }}</button>
    <button class="btn" @click="openFilters()" aria-haspopup="dialog"><flux:icon.adjustments-horizontal class="size-4"/>{{ __('Filters') }} @if($activeCount)<b>{{ $activeCount }}</b>@endif</button>
    <button class="btn" aria-label="{{ __('Dashboard tools') }}" :aria-expanded="tools" @click="tools=!tools;$dispatch('dashboard-tools',{open:tools})">⋮</button>
    @if($since==='custom')<small>{{ $left->format('Y-m-d H:i:s') }} → {{ $right->format('Y-m-d H:i:s') }} UTC</small>@endif
    @foreach(['times'=>__('Period'),'filters'=>__('Filters')] as $sheet=>$heading)
    <dialog wire:ignore.self x-ref="{{ $sheet }}" class="mobile-sheet" aria-label="{{ $heading }}" @click.self="$el.close()" @resize.window="if(innerWidth>740)$el.close()">
        <div class="sheet-title line" @touchstart.passive="startY=$event.touches[0].clientY" @touchend.passive="if(startY!==null && $event.changedTouches[0].clientY-startY>55)$el.closest('dialog').close();startY=null">
            <h2>{{ $heading }}</h2><button class="btn" aria-label="{{ __('Close') }}" @click="$el.closest('dialog').close()">×</button>
        </div>
        @if($sheet==='times')
        <div class="sheet-body">
            <div class="grid grid-cols-3 gap-2">
                @foreach($options as $code=>$label)
                <button class="btn" aria-pressed="{{ $since===$code?'true':'false' }}" @click="$wire.period('{{ $code }}');$refs.times.close()">{{ $label }}</button>
                @endforeach
            </div>
            <form class="grid gap-3" x-data="{badRange:false}" @input="badRange=false" @submit.prevent="
                badRange=$refs.endDate.valueAsNumber <= $refs.startDate.valueAsNumber
                if(!badRange){
                    $wire.period('custom',$refs.startDate.value.slice(0,19).padEnd(19,':00'),$refs.endDate.value.slice(0,19).padEnd(19,':00'))
                    $el.closest('dialog').close()
                }">
                <h3>{{ __('Custom period') }} · UTC</h3>
                <label>{{ __('From') }}<input class="ctrl" x-ref="startDate" type="datetime-local" step="1" required value="{{ ($left??$right->subDay())->format('Y-m-d\TH:i:s') }}"></label>
                <label>{{ __('To') }}<input class="ctrl" x-ref="endDate" type="datetime-local" step="1" required value="{{ $right->format('Y-m-d\TH:i:s') }}"></label>
                <p x-cloak x-show="badRange" role="alert" class="health-warning caution">{{ __('End must follow start.') }}</p>
                <button class="btn primary">{{ __('Apply') }}</button>
            </form>
        </div>
        @else
        <form @submit.prevent="invalid=!(await $wire.applyDashboardFilters(draft)); if(!invalid) $refs.filters.close()">
            <div class="sheet-body">
                <label>{{ __('Advanced search') }}<textarea class="ctrl" rows="2" maxlength="500" x-model="draft.search" placeholder="level:error AND status:>=500"></textarea></label>
                @if($fieldName!=='')<label><input type="checkbox" x-model="draft.removeField"> {{ __('Remove') }} · {{ $fieldName }} = {{ $fieldValue }}</label>@endif
                @foreach($lists as $k=>[$label,$choices])
                <select class="ctrl" aria-label="{{ $label }}" x-model="draft.{{ $k }}" @if($k==='source') x-ref="streams" @endif @if($k==='appFilter') @change="if($event.target.value && $refs.streams.selectedOptions[0]?.dataset.project !== $event.target.value) draft.source=''" @endif>
                    <option value="">{{ $label }}</option>
                    @foreach($choices as $v=>$caption)
                    <option value="{{ $v }}" @if($k==='source' && !$current) data-project="{{ $streams->firstWhere('id',$v)->project_id }}" :disabled="!!draft.appFilter && draft.appFilter!='{{ $streams->firstWhere('id',$v)->project_id }}'" @endif>{{ $caption }}</option>
                    @endforeach
                </select>
                @endforeach
                <label>{{ __('Environment') }}<input class="ctrl" x-model="draft.env" placeholder="production"></label>
                <div class="grid grid-cols-2 gap-3">
                    <label>HTTP<input type="number" class="ctrl" min="100" max="599" x-model="draft.httpCode"></label>
                    <label>{{ __('Release') }}<input class="ctrl" x-model="draft.releaseFilter"></label>
                </div>
                <details><summary>{{ __('Add to query') }}</summary>
                    <div class="grid grid-cols-2 gap-3 mt-2">
                    @foreach(['country'=>[__('Country'),'FR'],'asn'=>['ASN','AS16276'],'field'=>[__('Field'),'tags.method'],'value'=>[__('Value'),'POST']] as $k=>[$label,$hint])
                        <label>{{ $label }}<input class="ctrl" placeholder="{{ $hint }}" x-model="draft.{{ $k }}"></label>
                    @endforeach
                    </div>
                </details>
            </div>
            <div class="sheet-footer">
                <span x-show="invalid" x-cloak role="alert" class="text-red-500 w-full">{{ __('Invalid query') }}</span>
                <button type="button" class="btn" @click="$wire.clearFilters();$refs.filters.close()">{{ __('Reset filters') }}</button>
                <button class="btn primary" wire:loading.attr="disabled">{{ __('Apply') }}</button>
            </div>
        </form>
        @endif
    </dialog>
    @endforeach
</div>
