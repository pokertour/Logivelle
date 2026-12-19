<div class="content pipeline space-y-5">
@php
$size = function($n) {
 $i=$n>0?min(4,(int)floor(log($n,1024))):0;
 return number_format($n/(1024**$i),$i?2:0,'.',' ').' '.['B','KiB','MiB','GiB','TiB'][$i];
};
@endphp
<div class="line"><h1>{{ $app->name }} / {{ __('Parsing & storage') }}</h1>
<x-link class="btn" :href="'/'.$project.'/settings'">{{ __('Streams and settings') }}</x-link></div>
<div class="metrics">
@foreach([__('Received')=>$size($stats->input),__('JSON before gzip')=>$size($stats->packed),__('Compressed')=>$size($stats->compressed),__('Space saved')=>$stats->packed?round(100*(1-$stats->compressed/$stats->packed),1).' %':'—'] as $label=>$value)
<div class="panel metric"><div><span class="muted">{{ $label }}</span><strong>{{ $value }}</strong></div></div>
@endforeach
</div>
<p class="muted">{{ __('Retained events only. Received counts request bodies since the upgrade. Savings compare archived JSON with gzip and exclude SQL indexes.') }}</p>
<div class="line">
<span>{{ __('Pending compression') }} · <b>{{ $stats->pending??0 }}</b></span>
<span>{{ __('Matched') }} · <b>{{ $stats->matched??0 }}</b></span>
<span>{{ __('Unmatched') }} · <b>{{ $stats->unmatched??0 }}</b></span>
<span>{{ __('Destination') }} · <b>{{ $targets[$app->destination_id]->name??__('Database') }}</b></span>
<button class="btn" wire:click="$refresh">{{ __('Refresh') }}</button></div>
@if($stats->orphaned)<p role="alert" class="text-rose-500">{{ __('External deletion pending.') }} {{ $stats->orphaned }}</p>@endif
@if($app->archive_failure)<p role="alert" class="text-rose-500">{{ __('Archive failed. Local payloads retained.') }} {{ $app->archive_failure }} UTC</p>@endif
<div class="feedback" aria-live="polite">
@if($errors->any())<p role="alert" class="text-rose-500">{{ $errors->first() }}</p>@endif
@if(session('saved'))<p class="text-emerald-500">{{ __('Done') }}</p>@endif
</div>
<section class="card space-y-4">
<h2>{{ __('Stream policies') }}</h2>
@forelse($streams as $s)
<div class="policy"><b>{{ $s->name }}</b><span>{{ $parsers[$s->parser_id]->name??__('Plain text') }}</span><span>{{ $s->retention_hours??($app->days*24) }} h</span></div>
@empty <p>{{ __('Add a stream in application settings first.') }}</p>@endforelse
@if($admin && $streams->count())
<form wire:submit="assign" class="line items-end">
<label>{{ __('Stream') }}<select class="ctrl" wire:model.live="stream">@foreach($streams as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></label>
<label>{{ __('Parser') }}<select class="ctrl" wire:model="parser" wire:key="p-{{ $stream }}-{{ $parsers->count() }}"><option value="">{{ __('Plain text') }}</option>@foreach($parsers as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></label>
<label>{{ __('Retention in hours') }}<input class="ctrl" type="number" wire:model="hours" min="1" max="87600" placeholder="{{ __('Inherit') }} · {{ $app->days*24 }} h"></label>
<button class="btn primary">{{ __('Apply') }}</button></form>
<p class="muted">{{ __('Leave hours blank to inherit. Shortening retention permanently deletes older events on the next cleanup.') }}</p>
@endif
</section>
@if($admin)
<section class="card space-y-4">
<div class="line"><h2>{{ __('Parser library') }}</h2><button class="btn" wire:click="freshParser">+ {{ __('New parser') }}</button></div>
<div class="flex flex-wrap gap-2">@foreach($parsers as $p)<button class="btn {{ $editing===$p->id?'active':'' }}" wire:click="edit({{ $p->id }})">{{ $p->name }}</button>@endforeach</div>
<div class="grid lg:grid-cols-2 gap-6">
<form wire:submit="saveParser" class="space-y-3">
<div class="grid sm:grid-cols-2 gap-3">
<label>{{ __('Name') }}<input class="ctrl" required maxlength="80" wire:model="name"></label>
<label>{{ __('Format') }}<select class="ctrl" wire:model.live="definition.kind">@foreach(array_keys(\App\LogParser::PRESETS) as $kind)<option value="{{ $kind }}">{{ ['regex'=>__('Custom regex'),'json'=>'JSON','nginx'=>'Nginx · access','apache'=>'Apache · access','php'=>'PHP-FPM','node'=>'Node.js','monolog'=>'Monolog / Symfony'][$kind]??ucfirst($kind) }}</option>@endforeach</select></label>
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
<button class="btn primary">{{ $editing?__('Save new version'):__('Create parser') }}</button>
</form>
<div class="space-y-3">
<label>{{ __('Live preview · up to five examples') }}
<textarea class="ctrl" rows="4" maxlength="16000" wire:model.live.debounce.500ms="sample" placeholder="[2026-03-15 14:32:18] production.ERROR: Database connection failed"></textarea></label>
<pre>{{ $preview===null?__('Paste sample logs to inspect fields.'):json_encode($preview,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) }}</pre>
@if($editing)
<details><summary>{{ __('Version history') }}</summary>
@foreach($versions as $v)<button class="btn" wire:click="edit({{ $editing }},{{ $v->id }})">#{{ $v->id }} · {{ $v->created_at }} UTC · {{ __('Load') }}</button>@endforeach</details>
@endif
<details><summary>{{ __('Import or copy JSON') }}</summary>
<textarea class="ctrl w-full" aria-label="JSON" rows="7" wire:model="transfer"></textarea>
<button class="btn" wire:click="import">{{ __('Import as draft') }}</button></details>
</div>
</div>
</section>
<section class="card space-y-4">
<h2>{{ __('Archive storage') }}</h2>
<p>{{ __('New blocks use the selected destination. Keep previous destinations accessible until their blocks expire.') }}</p>
<form wire:submit="activate" class="line">
<select class="ctrl grow" aria-label="{{ __('Destination') }}" wire:model="target"><option value="">{{ __('Database') }}</option>
@foreach($targets as $t)<option value="{{ $t->id }}">{{ $t->name }} / {{ $t->driver }}</option>@endforeach</select>
<button class="btn primary">{{ __('Apply') }}</button></form>
@if(auth()->user()->admin)
<details><summary>+ {{ __('New destination') }}</summary>
<form class="space-y-3" x-data="{pw:''}" x-on:submit.prevent="await $wire.destination(pw);pw=''">
<label>{{ __('Name') }}<input class="ctrl" wire:model="destinationName" required></label>
<label>{{ __('Backend') }}<select class="ctrl" wire:model.live="driver"><option value="path">{{ __('Local path') }}</option><option value="nfs">NFS</option><option value="s3">S3</option><option value="ftps">FTPS</option><option value="ftp">FTP</option></select></label>
@if($driver==='s3')
<label>Bucket<input class="ctrl" wire:model="bucket" required></label>
<label>{{ __('Region') }}<input class="ctrl" wire:model="region" placeholder="eu-west-3" required></label>
@else
<label>{{ __('Relative directory') }}<input class="ctrl" wire:model="folder" required placeholder="archives/team"></label>
@if($driver==='nfs')<p class="muted">{{ __('Mount NFS first and create the .logivelle-volume marker.') }}</p>@endif
@endif
@if(in_array($driver,['ftp','ftps']))
<label>{{ __('Allowed host') }}<input class="ctrl" wire:model="host" required></label>
@if($driver==='ftp')<p class="text-rose-500">{{ __('FTP sends credentials and logs in clear text.') }}</p>@endif
@endif
@if(in_array($driver,['ftp','ftps','s3']))
<label>{{ __('Username or access key') }}<input class="ctrl" wire:model="username" required></label>
<label>{{ __('Password or secret') }}<input class="ctrl" type="password" x-model="pw" autocomplete="new-password" required></label>
@endif
<button class="btn">{{ __('Test and activate') }}</button></form>
</details>
@endif
</section>
@endif
</div>
