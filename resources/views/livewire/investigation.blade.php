<div class="content space-y-5">
    <div class="line flex-wrap gap-3"><h1><flux:icon.shield-check class="cue green"/>{{ $app->name }} / {{ __('Security investigation') }}</h1><button class="btn" wire:click="$refresh"><flux:icon.arrow-path class="size-4"/>{{ __('Refresh') }}</button></div>
    <div class="grid gap-3 grid-cols-2 md:grid-cols-3 xl:grid-cols-4">
        @foreach(\App\Investigation::TYPES as $kind)
            <button class="card text-left space-y-2 {{ $signal===$kind?'ring-1 ring-teal-400':'' }}" wire:click="$set('signal','{{ $signal===$kind?'':$kind }}')">
                <h2 class="flex-wrap break-words"><flux:icon.shield-exclamation class="cue {{ ['red','blue','green','red','blue','red','blue'][$loop->index] }}"/>{{ __($kind) }}</h2>
                <strong class="font-mono text-2xl">{{ $result['counts'][$kind]??0 }}</strong>
            </button>
        @endforeach
    </div>
    <p class="muted">{{ __('Review these signals manually. VPNs and delayed events can affect results.') }}</p>
    @if($manage)
    <details class="card space-y-3">
        <summary>{{ __('Watchlist') }} · {{ $watch->count() }}</summary>
        <form wire:submit="add" class="flex gap-2 flex-wrap">
            <select class="ctrl" wire:model="kind" aria-label="{{ __('Type') }}"><option value="ip">IP</option><option value="country">{{ __('Country') }}</option><option value="asn">ASN</option></select>
            <input class="ctrl grow" wire:model="indicator" placeholder="192.0.2.1 / ip_… / FR / AS64500" aria-label="{{ __('Indicator') }}">
            <button class="btn primary">{{ __('Add') }}</button>
        </form>
        @error('indicator')<p role="alert">{{ $message }}</p>@enderror
        <div class="flex flex-wrap gap-2">@foreach($watch as $entry)<button class="btn" wire:click="remove({{ $entry->id }})">{{ $entry->indicator }} ×</button>@endforeach</div>
    </details>
    @endif
    <section class="card space-y-4">
        <h2><flux:icon.clock class="cue blue"/>{{ __('Timeline') }} · UTC</h2>
        <form wire:submit="$set('limit',25)" class="flex flex-wrap gap-2">
            <input class="ctrl grow" wire:model="ip" placeholder="IP / ip_…" aria-label="IP">
            <input class="ctrl grow" wire:model="account" placeholder="{{ __('Account') }}" aria-label="{{ __('Account') }}">
            <select class="ctrl" wire:model="hours" aria-label="{{ __('Period') }}">@foreach([1,6,24,168] as $h)<option value="{{ $h }}">{{ $h }} h</option>@endforeach</select>
            <button class="btn primary">{{ __('Search') }}</button>
            <button class="btn" type="button" wire:click="clear">{{ __('Reset filters') }}</button>
        </form>
        @if($result['limited'])<p>{{ __('Showing the latest 2,000 matching events.') }}</p>@endif
        @forelse($rows->take(max(1,min(2000,$limit))) as $row)
            <article class="border-t border-current/10 pt-3 space-y-2 wrap-anywhere" wire:key="security-{{ $row['id'] }}">
                <div class="flex gap-3 flex-wrap items-center">
                    <x-link class="green font-mono" href="/{{ $project }}?sample={{ $row['id'] }}">#{{ $row['id'] }} · {{ $row['utc'] }}</x-link>
                    <span class="muted">{{ $row['stream'] }} / {{ $row['environment'] }}</span>
                    <span>{{ $row['country'] }} {{ $row['asn'] }}</span>
                </div>
                <div class="flex gap-2 flex-wrap items-center">
                    @foreach(['ip'=>'ip','user'=>'account'] as $field=>$target)
                        @if($row[$field])<button class="btn font-mono break-all" data-value="{{ $row[$field] }}" @click="$wire.$set('{{ $target }}',$el.dataset.value)">{{ $row[$field] }}</button>@endif
                    @endforeach
                    <span>{{ $row['message'] }}</span>
                </div>
                @foreach($row['signals'] as $name=>$why)<p class="text-amber-500">{{ __($name) }} · {{ $why }} @if($row['related'] && $name==='Impossible travel')<x-link href="/{{ $project }}?sample={{ $row['related'] }}">#{{ $row['related'] }}</x-link>@endif</p>@endforeach
            </article>
        @empty
            <p class="muted">{{ __('No matching events. Map IP or user fields in stream settings.') }}</p>
        @endforelse
        @if($rows->count()>$limit)<button class="btn" wire:click="$set('limit',{{ $limit+25 }})">{{ __('Load more') }}</button>@endif
    </section>
</div>
