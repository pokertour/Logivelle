<div class="content space-y-5" x-data="{key:''}" x-on:key-created="key=$event.detail.token">
@php($states=['working'=>__('In progress'),'waiting'=>__('Next release'),'open'=>__('Open'),'resolved'=>__('Resolved'),'ignored'=>__('Ignored')])
<div class="line">
<h1><flux:icon.squares-2x2 class="cue green"/>{{ $current?->name ?? __('Overview') }}{{ $showSettings?' / '.__('Settings'):'' }}</h1>
@if($current)
<div class="flex flex-wrap gap-2">
@if($showSettings && $access==="admin")<x-link class="btn" :href="'/'.$current->id.'/routing'"><flux:icon.arrows-right-left class="cue green"/>{{ __("Stream routing") }}</x-link>@endif
<x-link class="btn" :href="'/'.$current->id.'/pipeline'"><flux:icon.server-stack class="size-4"/>{{ __('Parsing & storage') }}</x-link>
<x-link class="btn" :href="'/'.$current->id.($showSettings?'':'/settings')"><flux:icon.adjustments-horizontal class="size-4"/>{{ $showSettings?__('Back to events'):__('Streams and settings') }}</x-link></div>
@endif
</div>
@if(!$current && auth()->user()->admin && !DB::table("projects")->exists() && !DB::table("privacy_settings")->where("scope","instance")->exists())
<x-link class="btn" href="/admin/privacy"><flux:icon.lock-closed class="cue green"/>{{ __("Choose a privacy profile before your first import") }}</x-link>
@endif
@php($labels=['auto'=>__('Automatic'),'text'=>__('Plain text'),'json'=>'JSON','php'=>'PHP-FPM','node'=>'Node.js','monolog'=>'Monolog / Symfony','syslog'=>'Syslog'])
@if($editor !== null && ($access === 'admin' || ($access === 'developer' && $editor === 0)))
@include('console.stream-editor')
@endif
@if($showSettings)
<div class="space-y-5">
@include('console.settings')
</div>
@else
<div class="space-y-5" @if(!$selected) wire:poll.visible.30s @endif>
@include('console.mobile')
@include('console.period')
@include('console.explorer')
@if($current && $setup && $access==='admin' && $agentLinked && !$received)
<div class="line card" wire:poll.visible.10s><span>{{ __('Agent linked. Waiting for the first log.') }}</span><x-link class="btn" :href="'/'.$project.'/agents'">{{ __('Check sources') }}</x-link></div>
@elseif($current && $setup && $access==='admin' && !$agentLinked)
@include('console.setup')
@elseif(!$current && $projects->isEmpty() && auth()->user()->admin)
<section class="card space-y-3"><h2><flux:icon.plus-circle class="cue green"/>{{ __('Create your first application') }}</h2><p>{{ __('An application groups logs from one service. Give it a name, then connect a source.') }}</p><livewire:account :welcome="true" key="welcome-account" /></section>
@endif

<section class="panel journal dashboard-journal">
<input type="search" class="ctrl compact-search" aria-label="{{ __('Search logs') }}" placeholder="{{ __('Search logs') }}" wire:model.live.debounce.400ms="search" maxlength="500">
<div class="line toolbar">
<div class="tabs">
@foreach(['events'=>__('Logs'),'issues'=>__('Incidents')] as $k=>$label)
<button class="{{ $mode===$k?'active':'' }}" wire:click="$set('mode','{{ $k }}')">{{ $label }}</button>
@endforeach
</div>
<button class="btn" wire:click="clearFilters"><flux:icon.arrow-path class="size-4"/> {{ __('Reset filters') }}</button>
</div>
<div class="filters">@include('console.filters')</div>
<div class="event columns"><span>{{ __('Level') }}</span><span>Message</span><span>{{ __('Status') }}</span><span>{{ $mode==='issues'?'Occurrences':'ID' }}</span><span>{{ __('Last received · UTC') }}</span><span></span></div>
@forelse($rows as $r)
<button class="event" wire:key="event-{{ $r->id }}" wire:click="$set('detail',{{ $r->id }})" :aria-expanded="$wire.detail === {{ $r->id }}">
<span class="badge {{ $r->level }}">{{ $r->level }}</span>
<span class="min-w-0 message"><b class="truncate block">{{ $r->message }}</b><small class="muted">{{ $r->project }} / {{ $r->stream }} · {{ $r->environment }}</small></span>
@if($r->severity >= $r->incident_rank)<span class="state {{ $r->status }}">{{ $r->regression?__('Regression'):$states[$r->status] }}</span>@else<span class="muted">—</span>@endif
<b>{{ $mode==='issues'?$r->occurrences:'#'.$r->id }}</b>
<time class="muted">{{ $r->received }}</time>
<flux:icon.chevron-right class="size-4 muted"/>
</button>
@empty
<div class="text-center py-14 px-5"><flux:icon.signal class="mx-auto mb-4 size-8 text-violet-500"/><b>{{ __('No events') }}</b>
<p class="muted mt-2">{{ !$projects->count() ? (auth()->user()->admin?__('Create an application under Management.'):__('Ask your administrator for access.')) : ($current && !$streams->count()?__('Open Streams and settings to add a stream.'):__('Check the filters or send an event to /api/v1/events.')) }}</p></div>
@endforelse
</section>
{{ $rows->links() }}
@if($selected)
@include('console.detail',['visibleIds'=>$rows->pluck('id')->all()])
@endif
</div>
@endif
</div>
