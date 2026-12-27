@php
$catalog = collect(json_decode($agent->catalog ?? '[]', true))->keyBy('source');
$hidden = json_decode($agent->ignored ?? '[]', true);
$available = collect(array_unique([...$inventory, ...$hidden]))->diff($rules->pluck('source'))
    ->map(function ($source) use ($catalog, $hidden) {
        $item = $catalog[$source] ?? [];
        $kind = $item['kind'] ?? match (explode(':', $source, 2)[0]) {
            'unit' => 'journald', 'compose', 'docker' => 'docker', 'file' => 'file',
            'local-syslog', 'syslog' => 'syslog', default => 'other',
        };
        return [
            'image'=>$item['image']??'', 'project'=>$item['project']??'',
            'source' => $source, 'kind' => $kind, 'name' => $item['name'] ?? $source,
            'ignored' => in_array($source, $hidden, true),
            'info' => implode(' · ', array_filter([$item['project'] ?? '', $item['image'] ?? '', $item['state'] ?? ''])),
        ];
    })->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
$types = ['docker'=>'Docker','journald'=>'Journald','syslog'=>'Syslog','file'=>__('Files'),'other'=>__('Other')];
@endphp
@if($available->isNotEmpty())
<section class="source-catalog" data-preview="/admin/agents/{{ $agent->id }}/preview" wire:key="catalog-{{ $agent->id }}" data-inventory="{{ $available->toJson() }}"
    x-data="sourceCatalog()" @agents-refreshed.window="reload()">
<div wire:ignore>
<div class="catalog-head">
<h2><flux:icon.magnifying-glass class="cue green"/>{{ __('Discovered sources') }}</h2>
<div class="catalog-tabs">
<button type="button" :aria-pressed="!hidden" @click="switchTab(false)">{{ __('Available sources') }} <b x-text="rows.filter(r=>!r.ignored).length"></b></button>
<button type="button" :aria-pressed="hidden" @click="switchTab(true)">{{ __('Ignored sources') }} <b x-text="rows.filter(r=>r.ignored).length"></b></button>
</div>
</div>
<div class="catalog-tools">
<input type="search" class="ctrl" x-model.debounce.120ms="q" placeholder="{{ __('Search name, project or image') }}" aria-label="{{ __('Filter sources') }}">
<select class="ctrl" x-model="filter" aria-label="{{ __('Source type') }}">
<option value="">{{ __('All source types') }}</option>
@foreach($types as $type=>$title)
<option value="{{ $type }}" :disabled="!kinds.includes('{{ $type }}')" x-text="@js($title)+' ('+pool.filter(r=>r.kind==='{{ $type }}').length+')'">{{ $title }}</option>
@endforeach
</select>
</div>
<div class="catalog-list">
<template x-for="row in visible" :key="row.source">
<div class="catalog-item">
<span class="catalog-kind" :data-kind="row.kind" x-text="(@js($types))[row.kind]"></span>
<div class="catalog-title"><b x-text="row.name" :title="row.source"></b><small class="muted" x-show="row.info" x-text="row.info"></small></div>
<div class="catalog-actions">
<button type="button" class="btn catalog-link" x-show="!hidden" :data-source="row.source" @click="assignSource(row)" :aria-label="@js(__('Associate'))+' '+row.name"><flux:icon.link class="size-4"/>{{ __('Associate') }}</button>
<form data-panel-form method="post">@csrf
<input type="hidden" name="agent" value="{{ $agent->id }}"><input type="hidden" name="source" :value="row.source">
<button class="btn" name="action" :value="row.ignored?'restore':'ignore'" :aria-label="(row.ignored?@js(__('Restore')):@js(__('Ignore')))+' '+row.name" x-text="row.ignored?@js(__('Restore')):@js(__('Ignore'))"></button>
</form>
</div>
</div>
</template>
</div>
<div class="catalog-empty" x-cloak x-show="!results.length">
<p class="muted" x-text="q || filter ? @js(__('No matching sources')) : (hidden ? @js(__('No ignored sources')) : @js(__('No available sources')))"></p>
<button type="button" class="btn" x-show="q || filter" @click="resetFilters()">{{ __('Reset filters') }}</button>
</div>
<footer class="catalog-foot" x-show="results.length">
<span aria-live="polite" x-text="(offset+1)+'–'+(offset+visible.length)+' / '+results.length"></span>
<select class="ctrl" aria-label="{{ __('Sources per page') }}" x-model.number="size">
@foreach([8,16,32] as $n)<option value="{{ $n }}">{{ $n }} / {{ __('page') }}</option>@endforeach
</select>
<div class="catalog-pages" x-show="pages>1">
<button type="button" class="btn" @click="page--" :disabled="page<=1" aria-label="{{ __('Previous page') }}"><flux:icon.chevron-left class="size-4"/></button>
<select class="ctrl" aria-label="{{ __('Go to page') }}" x-model.number="page">
<template x-for="n in pages" :key="n"><option :selected="n===page" :value="n" x-text="n+' / '+pages"></option></template>
</select>
<button type="button" class="btn" @click="page++" :disabled="page>=pages" aria-label="{{ __('Next page') }}"><flux:icon.chevron-right class="size-4"/></button>
</div>
</footer>
</div>
<dialog class="confirm-box" wire:ignore.self x-ref="assign">
<form data-panel-form method="post" class="space-y-4 p-5" @submit="$refs.assign.close()">@csrf
<h2 class="break-all" x-text="source"></h2>
<div class="space-y-2">
<p class="muted">{{ __('Suggested parser') }} · <b x-text="suggested"></b> · {{ __('Verify the application and format before linking.') }}</p>
@if(version_compare($agent->version??'0','0.16.0','>='))
<button type="button" class="btn" :disabled="checking" @click="inspect()" x-show="['file','journald','docker'].includes(kind)">{{ __('Check source and preview') }}</button>
<small class="muted">{{ __('Last three lines, metadata only. Messages stay on the host.') }}</small>
<p x-show="checking">{{ __('Waiting for agent sync') }}</p>
<template x-if="sample"><div class="space-y-2">
<p x-text="(@js(['ok'=>__('Readable'),'denied'=>__('Permission denied'),'unavailable'=>__('Check agent connectivity, permissions or a pending preview.'),'missing'=>__('Source unavailable')]))[sample.status]"></p>
<strong class="text-amber-500" x-show="sample.duplicate">{{ __('Already collected under another alias') }}</strong>
<template x-for="(line,index) in sample.lines||[]" :key="index"><button type="button" class="btn" @click="preset=line.format" :disabled="target!=='new'" x-text="line.format+' · '+line.level+' · '+line.bytes+' B'"></button></template>
</div></template>
@else
<small>{{ __('Preview requires agent 0.16 or later.') }}</small>
@endif
</div>
<input type="hidden" name="agent" value="{{ $agent->id }}"><input type="hidden" name="source" :value="source"><input type="hidden" name="action" value="route">
<label>{{ __('Destination stream') }}<select class="ctrl w-full" name="stream_id" x-model="target"><option value="new">{{ __('Create stream') }}</option>
@foreach($streams as $stream)<option value="{{ $stream->id }}">{{ $stream->project }} / {{ $stream->name }}</option>@endforeach
</select></label>
<fieldset x-show="target==='new'" :disabled="target!=='new'" class="space-y-3">
<label>Application<select x-model="project" name="project" class="ctrl w-full" required><option value="">—</option>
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
