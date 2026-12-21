@php
$catalog=collect(json_decode($agent->catalog??'[]',true))->keyBy('source');
$hidden=json_decode($agent->ignored??'[]',true);
$available=collect(array_unique(array_merge($inventory,$hidden)))->diff($rules->pluck('source'))->sortBy(fn($s)=>($catalog[$s]['project']??'').' '.$s);
@endphp
@if($available->count())
<section class="space-y-3" x-data="{q:'',hidden:false,source:'',kind:'',label:'',target:'new',preset:'auto'}">
<div class="line flex-wrap"><h2><flux:icon.magnifying-glass class="cue green"/>{{ __('Discovered sources') }} · {{ $available->count() }}</h2>
<input type="search" class="ctrl" x-model="q" placeholder="{{ __('Filter sources') }}">
<label class="flex items-center gap-2"><input type="checkbox" x-model="hidden">{{ __('Ignored') }} · {{ count($hidden) }}</label></div>
<div class="max-h-80 overflow-y-auto">
@foreach($available as $alias)
@php
$item=$catalog[$alias]??[];
$ignored=in_array($alias,$hidden,true);
$name=$item['name']??$alias;
@endphp
<div class="person line flex-wrap gap-2" data-text="{{ implode(' ',[$alias,$name,$item['image']??'',$item['project']??'']) }}" x-show="hidden===@js($ignored) && $el.dataset.text.toLowerCase().includes(q.toLowerCase())">
<div class="min-w-0 grow break-all"><small class="muted">{{ $item['project']??$item['kind']??'' }}</small> <b>{{ $name }}</b>
<p class="muted">{{ $item['image']??'' }} {{ $item['state']??'' }}</p></div>
@if(!$ignored)
<button class="btn" data-source="{{ $alias }}" data-kind="{{ $item['kind']??'' }}" data-name="{{ $name }}" @click="source=$el.dataset.source;kind=$el.dataset.kind;label=$el.dataset.name.slice(0,80);target='new';preset=kind==='journald'?'syslog':(/nginx.*access/i.test(label)?'nginx':(/apache.*access/i.test(label)?'apache':(/laravel/i.test(label)?'laravel':'auto')));$refs.assign.showModal()">{{ __('Associate') }}</button>
@endif
<form data-panel-form method="post">@csrf<input type="hidden" name="agent" value="{{ $agent->id }}"><input type="hidden" name="source" value="{{ $alias }}"><button class="btn" name="action" value="{{ $ignored?'restore':'ignore' }}">{{ $ignored?__('Restore'):__('Ignore') }}</button></form>
</div>
@endforeach
</div>
<dialog class="confirm-box" wire:ignore.self x-ref="assign">
<form data-panel-form method="post" class="space-y-4 p-5" @submit="$refs.assign.close()">@csrf
<h2 class="break-all" x-text="source"></h2>
<input type="hidden" name="agent" value="{{ $agent->id }}"><input type="hidden" name="source" :value="source"><input type="hidden" name="action" value="route">
<label>{{ __('Destination stream') }}<select class="ctrl w-full" name="stream_id" x-model="target"><option value="new">{{ __('Create stream') }}</option>
@foreach($streams as $stream)<option value="{{ $stream->id }}">{{ $stream->project }} / {{ $stream->name }}</option>@endforeach
</select></label>
<fieldset x-show="target==='new'" :disabled="target!=='new'" class="space-y-3">
<label>Application<select name="project" class="ctrl w-full" required><option value="">—</option>
@foreach($projects as $id=>$title)
@if(!$agent->dedicated_to || $id==$agent->dedicated_to)<option value="{{ $id }}">{{ $title }}</option>@endif
@endforeach
</select></label>
<label>{{ __('Stream') }}<input class="ctrl w-full" name="stream_name" x-model="label" required maxlength="80"></label>
<label>{{ __('Parser') }}<select name="preset" class="ctrl w-full" x-model="preset">
@foreach(\App\LogParser::formats() as $format)<option value="{{ $format }}">{{ $format }}</option>@endforeach
</select></label>
<label>{{ __('Retention in hours') }}<input name="hours" class="ctrl w-full" type="number" min="1" max="87600" placeholder="{{ __('Inherit') }}"></label>
</fieldset>
<fieldset x-show="kind==='docker'" :disabled="kind!=='docker'" class="flex gap-2 flex-wrap">
<select name="channel" class="ctrl"><option value="both">stdout + stderr</option><option>stdout</option><option>stderr</option></select>
<select name="history" class="ctrl"><option value="0">{{ __('New logs only') }}</option><option value="300">5 min</option><option value="3600">1 h</option><option value="86400">24 h</option></select></fieldset>
<div class="line"><button class="btn" type="button" @click="$refs.assign.close()">{{ __('Cancel') }}</button><button class="btn primary">{{ __('Allow source') }}</button></div>
</form></dialog>
</section>
@endif
