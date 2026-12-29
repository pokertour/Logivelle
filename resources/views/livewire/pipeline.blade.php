<div class="content pipeline space-y-5">
@php
$labels=['auto'=>__('Automatic'),'text'=>__('Plain text'),'json'=>'JSON','php'=>'PHP-FPM','node'=>'Node.js','monolog'=>'Monolog / Symfony','syslog'=>'Syslog'];
$size = function($n) {
 $i=$n>0?min(4,(int)floor(log($n,1024))):0;
 return number_format($n/(1024**$i),$i?2:0,'.',' ').' '.['B','KiB','MiB','GiB','TiB'][$i];
};
@endphp
<div class="line"><h1><flux:icon.circle-stack class="cue green"/>{{ $app->name }} / {{ __('Parsing & storage') }}</h1>
<x-link class="btn" :href="'/'.$project.'/settings'">{{ __('Streams and settings') }}</x-link></div>
<section class="card space-y-4">
<h2><flux:icon.adjustments-horizontal class="cue purple"/>{{ __('Parsing activity') }}</h2>
<p class="muted">{{ __('Native JSON skips the text parser. Counts reflect retained events, including those received before a configuration change.') }}</p>
@forelse($streams as $s)
@php($jsonCount=$usage[$s->id]->structured??0)
@php($textCount=$usage[$s->id]->text_count??0)
<div class="policy"><div><b>{{ $s->name }}</b> · {{ $jsonCount ? ($textCount ? __('Mixed') : __('Native JSON')) : ($textCount ? __('Text input') : __('No known format')) }}
<div class="muted">JSON · {{ $jsonCount }} &nbsp; / &nbsp; {{ __('Text input') }} · {{ $textCount }}</div></div>
<span>{{ $s->preset ? ($labels[$s->preset]??ucfirst($s->preset)) : ($parsers[$s->parser_id]->name??__('Default')) }}<br><small class="muted">{{ $textCount ? __('Text received') : __('Text parser unused') }}</small></span><span>{{ $s->retention_hours??($app->days*24) }} h</span></div>
@empty <p>{{ __('Add a stream in application settings first.') }}</p>@endforelse
@if($admin && $streams->count())
<div class="line flex-wrap gap-2 items-end">
<label>{{ __('Native JSON rules') }} · {{ __('Stream') }}<select class="ctrl" wire:model.live="stream">@foreach($streams as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></label>
<x-link class="btn" :href="'/'.$project.'/settings?edit='.$stream">{{ __('Edit stream') }} →</x-link>
</div>
@include('livewire.native-rules')

@endif
</section>
@if($admin)
@if($drift)<p role="alert" class="text-amber-500">{{ __('Possible format change. At least four of the last five logs did not match.') }}</p>@endif
<details wire:ignore.self id="studio"  class="card space-y-4" @if($sample!=='' || $editing || request()->boolean('studio')) open @endif>
<summary>{{ __('Custom parsers and visual editor') }}</summary>
<div class="line"><h2><flux:icon.book-open class="cue purple"/>{{ __('Parser library') }}</h2><button class="btn" wire:click="freshParser">+ {{ __('New parser') }}</button></div>
<div class="flex flex-wrap gap-2">@foreach($parsers as $p)<button class="btn {{ $editing===$p->id?'active':'' }}" wire:click="edit({{ $p->id }})">{{ $p->name }}</button>@endforeach</div>
<div class="stream-context flex flex-wrap items-end gap-3">
<label class="grow">{{ __('Source stream') }}
<select class="ctrl w-full" wire:model.live.number="source">
<option value="">{{ __('Paste samples only') }}</option>
@foreach($streams as $option)<option value="{{ $option->id }}">{{ $option->name }}</option>@endforeach
</select></label>
@if($selected)
<div class="grow"><small class="muted">{{ __('Current text parser') }}</small>
<div class="green">{{ $selected->preset ? ($labels[$selected->preset]??ucfirst($selected->preset)) : ($parsers[$selected->parser_id]->name??__('Default')) }}</div></div>
<x-link class="btn" :href="'/'.$project.'/settings?edit='.$selected->id">{{ __('Edit stream') }} ↗</x-link>
@endif
</div>
<div class="grid xl:grid-cols-[minmax(0,2fr)_minmax(0,3fr)] gap-6">
<form wire:submit="saveParser" class="space-y-3">
<div class="grid sm:grid-cols-2 gap-3">
<label>{{ __('Name') }}<input class="ctrl" required maxlength="80" wire:model="name"></label>
<label>{{ __('Format') }}<select class="ctrl" wire:model.live="definition.kind"><option value="auto">{{ __('Automatic') }}</option>@foreach(array_keys(\App\LogParser::PRESETS) as $kind)<option value="{{ $kind }}">{{ ['regex'=>__('Custom regex'),'json'=>'JSON','nginx'=>'Nginx · access','apache'=>'Apache · access','php'=>'PHP-FPM','node'=>'Node.js','monolog'=>'Monolog / Symfony'][$kind]??ucfirst($kind) }}</option>@endforeach</select></label>
</div>
@if(($definition['kind']??'')==='regex')
<label>{{ __('Pattern without delimiters') }}<textarea class="ctrl" rows="3" placeholder="^(?&lt;level&gt;\w+) (?&lt;message&gt;.+)$" wire:model.live.debounce.500ms="definition.pattern"></textarea></label>
<small class="muted">{{ __('Named captures') }} · message, level, environment, timestamp</small>
@elseif(in_array($definition['kind']??'',['json','docker']))
<label>{{ __('Message path') }}<input class="ctrl" wire:model.live.debounce.400ms="definition.message_path" placeholder="data.message"></label>
<label>{{ __('Level path') }}<input class="ctrl" wire:model.live.debounce.400ms="definition.level_path" placeholder="data.level"></label>
@endif
<div class="grid sm:grid-cols-2 gap-3">
<label>{{ __('Default level') }}<select class="ctrl" wire:model.live="definition.level">@foreach(\App\LogParser::LEVELS as $l)<option>{{ $l }}</option>@endforeach</select></label>
<label>{{ __('No match') }}<select class="ctrl" wire:model.live="definition.failure"><option value="reject">{{ __('Reject batch') }}</option><option value="keep">{{ __('Keep raw') }}</option></select></label>
</div>
<label class="check"><input type="checkbox" wire:model.live="definition.multiline">{{ __('One multiline event per text request') }}</label>
<label class="check"><input type="checkbox" wire:model.live="definition.raw">{{ __('Keep raw text after masking') }}</label>
<details><summary>{{ __('Dates, exclusions and masking') }}</summary>
<div class="space-y-3">
<label>{{ __('Time zone') }}<input class="ctrl" wire:model.live.blur="definition.timezone" placeholder="Europe/Paris"></label>
<label>{{ __('Date format') }}<input class="ctrl" wire:model.live.blur="definition.date_format"></label>
<label>{{ __('Exclude matching lines') }}<input class="ctrl" wire:model.live.blur="definition.exclude" placeholder="^DEBUG"></label>
<label>{{ __('Mask matching text') }}<input class="ctrl" wire:model.live.blur="definition.mask" placeholder="user_id=\d+"></label></div>
</details>
@if($editing)
<p class="muted">{{ __('Saving a new version affects every stream using this parser.') }}</p>
@elseif($selected)
<button class="btn primary" type="button" wire:click="saveParser(true)" wire:loading.attr="disabled">{{ __('Create and apply to') }} · {{ $selected->name }}</button>
@endif
<button class="btn" wire:loading.attr="disabled">{{ $editing?__('Save new version'):__('Save to library') }}</button>
</form>
<div class="space-y-3">
@include('livewire.workbench')
@if($editing)
<details><summary>{{ __('Version history') }}</summary>
@foreach($versions as $v)<button class="btn" wire:click="edit({{ $editing }},{{ $v->id }})">#{{ $v->id }} · {{ $v->created_at }} UTC · {{ __('Load') }}</button>@endforeach</details>
@endif
<details><summary>{{ __('Import or copy JSON') }}</summary>
<textarea class="ctrl w-full" aria-label="JSON" rows="7" wire:model="transfer"></textarea>
<button class="btn" wire:click="import">{{ __('Import as draft') }}</button></details>
</div>
</div>
</details>
@endif
<details class="card space-y-4"><summary>{{ __('Storage statistics') }}</summary>
<div class="metrics">
@foreach([__('Received')=>$size($stats->input),__('JSON before compression')=>$size($stats->packed),__('Compressed')=>$size($stats->compressed),__('Space saved')=>$stats->packed?round(100*(1-$stats->compressed/$stats->packed),1).' %':'—'] as $label=>$value)
<div class="panel metric"><div class="tile"><flux:icon :name="['arrow-down-tray','document-text','archive-box','chart-pie'][$loop->index]" class="size-5"/></div><div><span class="muted">{{ $label }}</span><strong>{{ $value }}</strong></div></div>
@endforeach
</div>
<p class="muted">{{ __('Retained events only. Received counts request bodies since the upgrade. Savings compare archived JSON with stored blocks and exclude SQL indexes.') }}</p>
<div class="line">
<span>{{ __('Total') }} · <b>{{ $stats->total }}</b></span>
<span>{{ __('Native JSON') }} · <b>{{ $stats->native_count??0 }}</b></span>
@if($unknown=$stats->total-$stats->native_count-$stats->matched-$stats->unmatched)<span>{{ __('Unknown format') }} · <b>{{ $unknown }}</b></span>@endif
<span>{{ __('Pending compression') }} · <b>{{ $stats->pending??0 }}</b></span>
<span>{{ __('Matched') }} · <b>{{ $stats->matched??0 }}</b></span>
<span>{{ __('Unmatched') }} · <b>{{ $stats->unmatched??0 }}</b></span>
<button class="btn" wire:click="$refresh">{{ __('Refresh') }}</button></div>
@if($stats->orphaned)<p role="alert" class="text-rose-500">{{ __('External deletion pending.') }} {{ $stats->orphaned }}</p>@endif
@if($app->archive_failure)<p role="alert" class="text-rose-500">{{ __('Archive failed. Local payloads retained.') }} {{ $app->archive_failure }} UTC</p>@endif
</details>
</div>
