<section x-data="{ filters:false }" class="card space-y-4">
<div class="line flex-wrap">
<span class="state {{ $ceiling===null?'resolved':'ignored' }}">{{ $ceiling===null?__('Live').' · 3–15 s':__('Paused') }}</span>
<span class="muted">{{ __('Latest 60 events · UTC') }}</span>
<button class="btn" wire:click="freeze({{ $events->first()?->id ?? 0 }})">{{ $ceiling===null?__('Pause'):__('Resume') }}</button>
</div>
<button class="btn tail-tools-toggle" @click="filters=!filters" :aria-expanded="filters">{{ __("Filters") }}</button>
<div class="tail-tools space-y-4" :class="{ 'tail-open': filters }">
@include('console.period')
<div class="flex flex-wrap gap-2">@include('console.extra-filters')</div>
<input class="ctrl w-full" aria-label="{{ __('Advanced search') }}" wire:model.live.debounce.400ms="expression" maxlength="500" placeholder="level:error env:production status:500">
@unless(\App\Explorer::valid($expression))<p role="alert">{{ __("Invalid query") }}</p>@endunless
<div class="flex flex-wrap gap-2">
@foreach(['level:error','env:production','status:500','state:open'] as $term)
<button type="button" class="btn font-mono" wire:click="$set('expression','{{ $term }}')">{{ $term }}</button>
@endforeach
<button class="btn" wire:click="$set('expression','')" @click="$wire.filterField()">{{ __('Reset filters') }}</button>
</div>
<details><summary>{{ __('Save search') }}</summary>
<form class="flex flex-wrap gap-3 items-center mt-4" wire:submit="saveSearch">
<input class="ctrl" placeholder="{{ __('Name') }}" aria-label="{{ __('Name') }}" wire:model="name" maxlength="60" required>
<label><input type="checkbox" wire:model="shared"> {{ __('Share with this application') }}</label>
<button class="btn primary">{{ __('Save') }}</button>
</form>
<p class="muted mt-3">{{ __('Combine text with filters. Quote values containing spaces. Never save secrets.') }}</p>
<code>level:warning env:staging request_id:abc release:1.0 stream:"Web API" status:404 state:open</code>
</details>
@if(count($searches))
<div class="flex flex-wrap gap-3">
@foreach($searches as $item)
<div wire:key="filter-{{ $item->id }}" class="flex gap-1">
<button class="btn" wire:click="applySearch({{ $item->id }})">{{ $item->name }} @if($item->shared) · {{ __('Shared') }} @endif</button>
@if($item->user_id===auth()->id())
<x-confirm :message="__('Remove saved search?')" action="$wire.forgetSearch({{ $item->id }})">×</x-confirm>
@endif
</div>
@endforeach
</div>
@endif
</div>
</section>
<section class="panel" wire:key="{{ $ceiling===null && !$selected?'running':'paused' }}" @if($ceiling===null && !$selected) x-data="adaptiveTail()" @endif>
@forelse($events as $row)
<button type="button" class="tail-line w-full text-left" wire:key="line-{{ $row->id }}" wire:click="$set('detail',{{ $row->id }})" :aria-expanded="$wire.detail === {{ $row->id }}">
<time>{{ $row->received }}</time>
<span class="badge {{ $row->level }}">{{ $row->level }}</span>
<span class="min-w-0"><span class="block truncate" title="{{ $row->message }}"><x-log-text :message="$row->message"/></span>
<small class="muted">{{ $row->stream }} · {{ $row->environment }} @if($row->release_name) · {{ $row->release_name }} @endif @if($row->http_status) · HTTP {{ $row->http_status }} @endif</small></span>
<code class="truncate muted">{{ $row->request_id ?: '#'.$row->id }}</code>
</button>
@empty <p class="muted text-center py-12">{{ __('No events') }}</p>@endforelse
</section>
@if($selected)
@include('console.detail',['visibleIds'=>$events->pluck('id')->all(),'current'=>null,'access'=>'reader','states'=>['working'=>__('In progress'),'waiting'=>__('Next release'),'open'=>__('Open'),'resolved'=>__('Resolved'),'ignored'=>__('Ignored')]])
@endif
