<div class="workbench space-y-3" x-data="window.parserWorkbench()" x-init="$watch('$wire.sample', () => changed())">
    <div class="line flex-wrap gap-2">
        <h2><flux:icon.code-bracket class="cue green"/>{{ __('Visual parser') }}</h2>
        <div class="flex flex-wrap gap-2">
            <button type="button" class="btn" @click="$wire.$set('sample','[2026-03-15 14:32:18] production.ERROR: Database connection failed')">{{ __('Example') }}</button>
            <input type="file" hidden x-ref="file" accept=".txt,.log,.json,.ndjson" @change="load($el.files[0]); $el.value=''">
            <button type="button" class="btn" @click="$refs.file.click()">{{ __('Open file') }}</button>
        </div>
    </div>
    @if($selected)
    <div class="flex gap-2 flex-wrap items-center">
        <details class="w-full" x-ref="recent" wire:ignore.self wire:key="recent-{{ $source }}" @keydown.escape="$el.open=false">
            <summary>{{ __('Select a log') }} · {{ $selected->name }}</summary>
            <input type="search" class="ctrl my-2" wire:model.live.debounce.300ms="search" placeholder="{{ __('Filter by message, ID or level') }}" aria-label="{{ __('Filter by message, ID or level') }}">
            <div class="flex flex-wrap gap-2 mb-2">
                <select class="ctrl" wire:model.live="severity" aria-label="{{ __('Level') }}"><option value="">{{ __('All levels') }}</option>@foreach(\App\LogParser::LEVELS as $l)<option>{{ $l }}</option>@endforeach</select>
                <select class="ctrl" wire:model.live.number="period" aria-label="{{ __('Period') }}">@foreach([0,1,24,168,720] as $h)<option value="{{ $h }}">{{ $h ? $h.' h' : __('All time') }}</option>@endforeach</select>
            </div>
            <div class="max-h-64 overflow-y-auto space-y-1">
                @forelse($choices->take(10) as $item)
                    <button type="button" class="sample-row recent-example" wire:key="example-{{ $item->id }}"
                        @click="$refs.recent.open=false; $wire.examples({{ $item->id }})">
                        <small>#{{ $item->id }} · {{ $item->level }} · {{ $item->received }} UTC</small>
                        <span class="wrap-anywhere">{{ Str::limit(\App\LogParser::clean($item->message), 180) }}</span>
                        <small class="green">{{ __('Use this example') }} ↗</small>
                    </button>
                @empty <p class="muted">{{ __('No matching logs') }}</p>
                @endforelse
            </div>
            <div class="line mt-2"><button class="btn" wire:click="browse(-1)" @disabled($page===1)>← {{ __('Previous') }}</button><span>{{ $page }}</span><button class="btn" wire:click="browse(1)" @disabled($choices->count()<=10)>{{ __('Next') }} →</button></div>
        </details>
        <button class="btn" wire:click="examples">{{ __('Last 10 logs') }}</button>
        <button class="btn" wire:click="testSource" wire:loading.attr="disabled">{{ __('Test last 100 text logs') }}</button>
        @if($trial)
        <p class="w-full green" role="status">{{ $trial['total'] ? round(100*$trial['matched']/$trial['total'],1).' %' : __('No text logs') }} · {{ __('Matched') }} {{ $trial['matched'] }}/{{ $trial['total'] }} · {{ __('Excluded') }} {{ $trial['excluded'] }} · {{ __('Message only') }} {{ $trial['fallback'] }}</p>
        @endif
        <small class="muted">{{ __('Saved raw text or message only') }}</small>
    </div>
    @endif
    <label>{{ __('Samples · 100 lines / 64 KiB') }}
        <textarea x-ref="sample" data-invalid="{{ __('Select a separate value on line one and use a unique field name.') }}" data-limit="{{ __('Invalid or oversized log.') }}" class="ctrl" rows="4" maxlength="65536" wire:model.live.debounce.300ms="sample" placeholder="[2026-03-15 14:32:18] production.ERROR: Database connection failed"></textarea>
    </label>
    <button type="button" class="btn" x-cloak x-show="suggested().some(t => t.field === 'message')" @click="detect()">{{ __('Map key-value fields') }}</button>
    <p class="muted">{{ __('Select values on the first line in any order. Key-value lines keep variable values. Other unmapped text stays literal. Remove secrets first.') }}</p>
    <div class="flex flex-wrap items-center gap-2">
        <select class="ctrl" x-model="field" aria-label="{{ __('Field') }}">
            @foreach(['message'=>'Message','timestamp'=>'Timestamp','level'=>'Level','environment'=>'Environment','ip'=>'IP','status'=>'HTTP status','url'=>'URL','duration'=>'Duration','custom'=>'Custom field','ignore'=>'Ignore'] as $k=>$label)
            <option value="{{ $k }}">{{ __($label) }}</option>
            @endforeach
        </select>
        <input x-cloak x-show="field==='custom'" class="ctrl" x-model="custom" placeholder="request_id" aria-label="{{ __('Custom field') }}">
        <button class="btn primary" @click="build()">{{ __('Map selection') }}</button>
        <div wire:ignore class="flex flex-wrap gap-2"><template x-for="(range,index) in ranges" :key="range.start">
            <button class="btn" @click="ranges.splice(index,1); generate()" x-text="range.field+' ×'"></button>
        </template></div>
    </div>
    <div class="space-y-3" wire:key="results-{{ md5(serialize([$sample,$definition])) }}">
    @if($sample !== '' && $needsMessage)
        <p class="muted" role="status">{{ __('Map the message to see the preview. You can add other fields first.') }}</p>
    @elseif(is_string($preview))
        <p class="text-rose-500">{{ $preview }}</p>
    @elseif($preview)
        @php([$kind,$score,$alternative]=$preview['suggestion'])
        @if($score)
        <div class="flex flex-wrap gap-2 items-center">
            <small class="muted">{{ __('First line estimate') }} · {{ $score }}%</small>
            @foreach(array_filter([$kind,$alternative]) as $candidate)
                <button class="btn" @click="ranges=[]; $wire.$set('definition.kind','{{ $candidate }}')">{{ __('Use') }} {{ ucfirst($candidate) }}</button>
            @endforeach
        </div>
        @endif
        <div class="line flex-wrap gap-2" aria-live="polite">
            <div class="flex gap-3 flex-wrap">@foreach($preview['counts'] as $state=>$count)<b>{{ __($state) }} · {{ $count }}</b>@endforeach</div>
            <small class="muted">{{ $preview['ms'] }} ms / log</small>
        </div>
        <div class="sample-list">
        @foreach($preview['rows'] as $i=>$entry)
            <button @click="row={{ $i }}" :aria-pressed="row==={{ $i }}" class="sample-row"><small>#{{ $i+1 }} · {{ __($entry['state']) }}</small><span>@foreach($entry['parts'] as [$key,$value])@if($key)<mark data-field="{{ $key }}" title="{{ $key }}">{{ $value }}</mark>@else{{ $value }}@endif@endforeach</span></button>
        @endforeach
        </div>
        @foreach($preview['rows'] as $i=>$entry)
        <div x-show="row==={{ $i }}" x-cloak wire:key="preview-row-{{ $i }}" class="space-y-2">
            @if($entry['event'])
            <div class="field-list">
            @foreach(array_merge($entry['event']['context']??[],array_diff_key($entry['event'],['context'=>true])) as $key=>$value)
                @if(is_scalar($value) && !str_starts_with((string)$key,'_'))
                <div><mark data-field="{{ $key }}">{{ $key }}</mark> {{ $value }}</div>
                @endif
            @endforeach
            </div>
            <details @if(count($preview['rows'])===1) open @endif><summary>{{ __('JSON payload') }}</summary><pre>{{ json_encode($entry['event'],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) }}</pre></details>
            @else
            <p>{{ $entry['error']??__('Excluded') }}</p>
            @endif
        </div>
        @endforeach
    @endif
</div>
</div>
