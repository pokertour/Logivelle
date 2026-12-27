<div class="space-y-3 border-l-2 border-teal-500 pl-3 wrap-anywhere">
    <div class="line flex-wrap gap-2">
        <h2>{{ __('Why this error?') }}</h2>
        <x-link class="green" href="/{{ $project }}/incidents?incident={{ $seed->issue_id }}">{{ __('Incident') }} #{{ $seed->issue_id }} ↗</x-link>
    </div>
    @if($deploy)
        <x-link class="green" href="/{{ $project }}/ops/releases">{{ $deploy->created_at }} UTC · {{ $deploy->release_name }} ↗</x-link>
        <p>{{ __('Incident errors in the previous hour') }} <b>{{ $before }}</b> · {{ __('From deployment to selection') }} <b>{{ $after }}</b></p>
        @if(!$before && $after)<p class="text-amber-500">{{ __('Possible regression. Check traffic and retention before attributing it to the release.') }}</p>@endif
    @endif
    <p class="muted">{{ __('Nearby errors by pattern · same stream and environment · ±5 min · latest 100') }}</p>
    @forelse($groups as $group)
        <button class="intel-signal" wire:click="$set('compare',{{ $group->first()->id }})"><b class="green">×{{ $group->count() }}</b><span>{{ Str::limit($group->first()->message,90) }}</span><span>{{ __('Compare') }} #{{ $group->first()->id }}</span></button>
    @empty
        <p>{{ __('No other errors in this window.') }}</p>
    @endforelse
    <form class="flex flex-wrap gap-2" wire:submit="$refresh">
        <input class="ctrl min-w-0 grow" type="number" required min="1" wire:model="compare" placeholder="{{ __('Compare with event ID') }}" aria-label="{{ __('Compare with event ID') }}">
        <button class="btn">{{ __('Compare') }}</button>
        @if($compare)<button type="button" class="btn" wire:click="$set('compare',null)">× {{ __('Close') }}</button>@endif
    </form>
    @if($other)
        <div class="grid grid-cols-2 gap-2 text-sm">
            <b>#{{ $event }}</b><b class="green">#{{ $compare }}</b>
            @forelse($diff as $key => $pair)
                <code class="col-span-2 muted">{{ $key }}</code>
                @foreach($pair as $value)<span class="min-w-0 wrap-anywhere">{{ is_string($value) ? $value : json_encode($value) }}</span>@endforeach
            @empty
                <span class="col-span-2">{{ __('No indexed differences') }}</span>
            @endforelse
        </div>
    @elseif($compare)<p>{{ __('Event unavailable') }}</p>@endif
    <div class="flex flex-wrap gap-2 items-center">
        <strong>{{ __('Investigation folder') }} · {{ $folder->count() }}/10</strong>
        @foreach(array_unique(array_filter([$event,$other?->id])) as $target)
            <button class="btn" wire:click="pin({{ $target }})" @disabled(!$folder->has($target) && $folder->count()>=10)>{{ $folder->has($target)?__('Unpin'):__('Pin') }} #{{ $target }}</button>
        @endforeach
        <button class="btn" x-data="{ copied:false }" data-link="{{ url('/'.$project.'/intelligence').'?'.http_build_query(['event'=>$event,'pins'=>$folder->keys()->implode(','),'compare'=>$other?->id,'exact'=>(int)$exact]) }}" x-on:click="navigator.clipboard.writeText($el.dataset.link).then(()=>{ copied=true; setTimeout(()=>copied=false,1800) })"><span x-show="!copied">{{ __('Copy investigation link') }}</span><span x-show="copied">{{ __('Copied') }}</span></button>
    </div>
    @foreach($folder as $entry)
        <button class="intel-signal" wire:click="$set('event',{{ $entry->id }})"><span>#{{ $entry->id }}</span><span>{{ Str::limit($entry->message,60) }}</span><time>{{ $entry->received }}</time></button>
    @endforeach
</div>
