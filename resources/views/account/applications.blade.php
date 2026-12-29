<div class="space-y-4" data-panel>
<div x-data="{query:''}" class="space-y-4">
<div class="line flex-wrap gap-3"><h2><flux:icon.squares-2x2 class="cue blue"/>Applications · {{ $apps->count() }}</h2>
<input type="search" class="ctrl" x-model="query" aria-label="{{ __('Search applications') }}" placeholder="{{ __('Search applications') }}"></div>
@foreach($apps as $app)
<section wire:key="app-{{ $app->id }}" class="card space-y-4" x-show="$el.dataset.search.includes(query.trim().toLowerCase())" data-search="{{ mb_strtolower($app->name) }}">
<div class="line flex-wrap gap-2">
<x-link class="text-lg font-semibold break-all" href="/{{ $app->id }}">{{ $app->name }}</x-link>
<span class="state {{ $app->paused?'open':'resolved' }}">{{ $app->paused?__('Ingestion paused'):__('Ingestion enabled') }}</span></div>
<p class="muted">{{ __('Streams') }} · {{ $app->streams }} &nbsp; / &nbsp; {{ __('Members') }} · {{ $app->members }} &nbsp; / &nbsp; {{ __('Retention') }} · {{ $app->days }} {{ __('days') }} &nbsp; / &nbsp; {{ number_format($app->quota,0,'.',app()->isLocale('fr') ? ' ' : ',') }} / min</p>
@if($app->deleting)
<p>{{ __('Archive cleanup pending') }}</p>
@else
<div class="flex flex-wrap items-center gap-2">
<x-link class="btn" href="/{{ $app->id }}/settings">{{ __('Streams and settings') }}</x-link>
<x-link class="btn" href="/{{ $app->id }}/diagnostics">{{ __('Ingestion diagnostics') }}</x-link>
<details wire:ignore.self><summary class="btn">{{ __('Rename') }}</summary>
<form data-panel-form method="post" action="/admin/applications/{{ $app->id }}" class="flex flex-wrap gap-2 mt-2">@csrf
<input type="hidden" name="action" value="rename"><input class="ctrl min-w-0" name="name" required maxlength="80" aria-label="{{ __('Application name') }}" value="{{ $app->name }}">
<button class="btn">{{ __('Save') }}</button></form></details>
<form data-panel-form method="post" action="/admin/applications/{{ $app->id }}">@csrf
<input type="hidden" name="action" value="{{ $app->paused?'resume':'pause' }}">
<x-confirm :message="($app->paused?__('Resume ingestion?'):__('Stop all incoming data? Retention and monitors stay active.')).' · '.$app->name">{{ $app->paused?__('Resume ingestion'):__('Pause ingestion') }}</x-confirm>
</form>
<form data-panel-form method="post" action="/admin/applications/{{ $app->id }}">@csrf @method('DELETE')
<x-confirm :phrase="$app->name" :message="__('Permanently delete this application, all streams, logs, archives and settings? Type :name to confirm.', ['name'=>$app->name])"><span class="text-red-500">{{ __('Delete application') }}</span></x-confirm>
</form>
</div>
@endif
</section>
@endforeach
<livewire:account/>
</div>
</div>
