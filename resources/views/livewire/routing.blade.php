<div class="content space-y-5 routing">
<div class="line flex-wrap"><h1><flux:icon.arrows-right-left class="cue green"/>{{ DB::table('projects')->where('id',$project)->value('name') }} / {{ __('Stream routing') }}</h1>
<x-link class="btn" :href="'/'.$project.'/settings'">{{ __('Streams and settings') }}</x-link></div>
<section class="card space-y-3">
<div class="routing-source">
<label class="grow">{{ __('Input stream') }} · v{{ $version }}
<select class="ctrl" wire:change="select($event.target.value)">
@foreach($streams as $s)<option value="{{ $s->id }}" @selected($s->id==$source)>{{ $s->name }}</option>@endforeach
</select></label>
<form wire:submit="createTarget">
<label>{{ __('New stream') }}<input class="ctrl" required maxlength="80" wire:model="name"></label>
<button class="btn">+ {{ __('Create') }}</button></form></div>
<p class="muted">{{ __('First match wins. Unmatched events stay in the input stream. Only unrestricted streams in this application are eligible.') }}</p>
</section>
@if($input)
@include('livewire.review-tools')
<div class="grid gap-4 items-start lg:grid-cols-[minmax(0,2fr)_minmax(16rem,1fr)]" wire:key="source-{{ $source }}">
<section class="min-w-0 space-y-3">
<div class="line flex-wrap gap-2"><h2>{{ __('Routing rules') }} · {{ count($rules) }}</h2>
<button class="btn" wire:click="add" @disabled(count($rules)>=16)>+ {{ __('Add rule') }}</button></div>
<p class="muted">{{ __('Use level for severity, channel for scheduled jobs or message for plain text. Drag the handle to change priority.') }}</p>
<div class="space-y-3" wire:key="layout-{{ $layout }}" wire:sort="move">
@forelse($rules as $i=>$rule)
<article class="card space-y-3" wire:key="route-{{ $source }}-{{ $i }}" wire:sort:item="{{ $i }}">
<div class="line flex-wrap gap-2">
<div class="flex items-center gap-2"><span wire:sort:handle class="cursor-grab text-emerald-500 font-mono">⠿ #{{ $i+1 }}</span>
<select class="ctrl" aria-label="{{ __('Conditions') }}" wire:model.change="rules.{{ $i }}.mode">
<option value="all">{{ __('All conditions') }}</option><option value="any">{{ __('Any condition') }}</option></select></div>
<div class="flex gap-1">
<button class="btn" wire:click="move({{ $i }},{{ $i-1 }})" @disabled(!$i) aria-label="{{ __('Move up') }}">↑</button>
<button class="btn" wire:click="move({{ $i }},{{ $i+1 }})" @disabled($loop->last) aria-label="{{ __('Move down') }}">↓</button>
<button class="btn" wire:click="remove({{ $i }})">{{ __('Remove') }}</button></div></div>
@foreach($rule['conditions'] as $j=>$condition)
@php($prefix="rules.$i.conditions.$j")
<div class="grid gap-2 sm:grid-cols-[1fr_1fr_1fr_auto]" wire:key="condition-{{ $i }}-{{ $j }}">
<input class="ctrl min-w-0" list="paths" aria-label="{{ __('Field') }}" wire:model.blur="{{ $prefix }}.field" placeholder="context.channel">
<select class="ctrl min-w-0" aria-label="{{ __('Operator') }}" wire:model.change="{{ $prefix }}.op">
@foreach(['is'=>'Equals','contains'=>'Contains','min'=>'At least','regex'=>'Regex'] as $op=>$label)<option value="{{ $op }}">{{ __($label) }}</option>@endforeach
</select>
<input class="ctrl min-w-0" aria-label="{{ __('Value') }}" wire:model.blur="{{ $prefix }}.value" maxlength="200" placeholder="schedule">
@if(count($rule['conditions'])>1)<button class="btn" aria-label="{{ __('Remove condition') }}" wire:click="remove({{ $i }},{{ $j }})">×</button>@endif
</div>
@endforeach
<div class="line flex-wrap gap-2">
<button class="btn" wire:click="condition({{ $i }})" @disabled(count($rule['conditions'])>=5)>+ {{ __('Condition') }}</button>
<label class="flex items-center gap-2"><input type="checkbox" wire:model.change="rules.{{ $i }}.copy">{{ __('Keep a copy in the input stream') }}</label>
</div>
<label class="flex gap-2 items-center"><flux:icon.arrow-right class="cue green"/>
<select class="ctrl" aria-label="{{ __('Destination') }}" wire:model.change="rules.{{ $i }}.target">
<option value="">{{ __('Choose a destination') }}</option>
@foreach($targets as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
</select></label>
</article>
@empty
<div class="card muted">{{ __('Add a rule to separate errors, scheduled tasks or other events.') }}</div>
@endforelse
</div>
<datalist id="paths">@foreach(['level','message','channel','context.channel','tags.channel','environment','http_status','context._agent.source'] as $field)<option value="{{ $field }}"></option>@endforeach</datalist>
@error('rules')<p role="alert">{{ $message }}</p>@enderror
<button class="btn primary" wire:click="save" wire:loading.attr="disabled">{{ __('Publish rules') }}</button>
</section>
<div class="min-w-0 space-y-4">
<section class="card space-y-3">
<h2><flux:icon.beaker class="cue blue"/>{{ __('Test routing') }}</h2>
<select class="ctrl" wire:model.live.boolean="native" aria-label="{{ __('Format') }}"><option value="0">{{ __('Input parser') }}</option><option value="1">{{ __('Native JSON') }}</option></select>
<textarea class="ctrl font-mono" rows="6" aria-label="{{ __('Sample logs') }}" maxlength="12000" wire:model.live.debounce.500ms="sample" placeholder='{"level":"info","message":"Backup","channel":"schedule"}'></textarea>
<p class="muted">{{ __('Up to five lines. Testing does not store events.') }}</p>
<div aria-live="polite">@foreach($preview as $result)<div class="py-1 break-words"><span class="muted">{{ $loop->iteration }} · </span>{{ $result }}</div>@endforeach</div>
</section>
@if($history->isNotEmpty())
<section class="card space-y-3"><h2>{{ __('Version history') }}</h2>
@foreach($history as $revision)
<details @if($loop->first) open @endif wire:key="rev-{{ $revision->id }}">
<summary>v{{ $revision->version }} · {{ $revision->created_at }} UTC</summary>
@php($stats=json_decode($revision->hits,true))
@foreach(decrypt($revision->definition) as $k=>$saved)
<div class="line my-2"><span>#{{ $k+1 }} → {{ $streams->get($saved['target'])?->name ?? __('Unavailable') }}</span><b>{{ $stats[$k] }}</b></div>
@endforeach
<div class="line my-2"><span>{{ __('Fallback') }}</span><b>{{ $stats['fallback'] }}</b></div>
<div class="line my-2"><span>{{ __("Excluded") }}</span><b>{{ $stats["ignored"]??0 }} · {{ number_format($stats["bytes"]??0) }} B</b></div>
<button class="btn" wire:click="loadVersion({{ $revision->version }})">{{ __('Load as draft') }}</button>
</details>
@endforeach
</section>
@endif
</div></div>
@endif
</div>
