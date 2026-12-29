<div class="content space-y-5">
    <div class="line flex-wrap"><h1><flux:icon.server-stack class="cue green"/>Administration / {{ __('Fleet operations') }}</h1>
        <x-link class="btn" href="/admin/agents">{{ __('Configuration templates') }} →</x-link>
    </div>
    @if(!$a)<p>{{ __('Register an agent') }}</p>@else
    <div class="line flex-wrap">
        <select class="ctrl" aria-label="{{ __('Agent') }}" wire:model.live="host">
            @foreach($hosts as $item)<option value="{{ $item->id }}">{{ $item->name }} · {{ $item->version??'—' }}</option>@endforeach
        </select>
        <button class="btn" wire:click="$refresh"><flux:icon.arrow-path class="size-4"/>{{ __('Refresh') }}</button>
    </div>
    <div class="grid lg:grid-cols-2 gap-4 items-start">
        <section class="card space-y-4 min-w-0">
            <h2><flux:icon.rocket-launch class="cue blue"/>{{ __('Update waves') }}</h2>
            <form class="space-y-3" wire:submit="save">
                <div class="grid grid-cols-2 gap-3">
                    <label>{{ __('Group') }}<input class="ctrl w-full" wire:model="group" placeholder="production" maxlength="48"></label>
                    <label>{{ __('Wave') }}<input type="number" class="ctrl w-full" min="1" max="20" wire:model="wave"></label>
                    <label>{{ __('Window start') }} · UTC<select class="ctrl w-full" wire:model="start">
                        <option value="">{{ __('Any time') }}</option>
                        @for($h=0;$h<24;$h++)<option value="{{ $h }}">{{ sprintf('%02d:00',$h) }}</option>@endfor
                    </select></label>
                    <label>{{ __('Duration in hours') }}<input class="ctrl w-full" type="number" min="1" max="23" wire:model="hours"></label>
                </div>
                <p class="muted">{{ __('Leave the group empty for independent updates. The daily window limits when an update can start.') }}</p>
                @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
                <button class="btn primary ml-auto">{{ __('Save') }}</button>
            </form>
            @if($members->isNotEmpty())
                <h3>{{ $a->cohort }} · {{ $members->count() }}</h3>
                @foreach($members as $member)
                    <div class="line flex-wrap border-t border-current/10 pt-2">
                        <span class="wrap-anywhere">{{ $member->wave }} · {{ $member->name }}</span>
                        <small class="muted">{{ $member->version??'—' }} · {{ $member->seen && $member->seen>=now()->subMinutes(3)->toDateTimeString()?__('Online'):__('Offline') }}</small>
                        @if($target && version_compare($member->version??'0',$target,'<') && ($hold=\App\Waves::hold($member,$target)))<small class="text-amber-500">{{ __($hold) }}</small>@endif
                    </div>
                @endforeach
                @if($target)
                    <x-confirm :message="__('Queue eligible hosts in the saved group, including manual agents?')" :action="'$wire.deploy(\''.$target.'\',\''.$a->cohort.'\')'">{{ __('Deploy by wave') }} · {{ $target }}</x-confirm>
                @else<p class="muted">{{ __('No verified release available.') }}</p>@endif
            @endif
        </section>
        <section class="card space-y-4 min-w-0">
            <div class="line flex-wrap"><h2><flux:icon.chart-bar class="cue green"/>{{ __('Buffer usage') }}</h2>
                <select wire:model.live="period" class="ctrl" aria-label="{{ __('Period') }}">@foreach([6,24,168] as $span)<option value="{{ $span }}">{{ $span }} h</option>@endforeach</select>
            </div>
            @if($samples->isEmpty())<p class="muted">{{ __('Waiting for the first five-minute sample.') }}</p>
            @else
                <strong class="font-mono text-2xl">{{ round(100*$samples->last()->used/$samples->last()->capacity,1) }}%</strong>
                <div class="flex items-end gap-0.5 h-32 border-b border-current/20">
                    @for($i=59;$i>=0;$i--)
                        <div class="flex-1 rounded-t-sm {{ $bins->get($i,0)>=80?'bg-amber-400':'bg-teal-400' }}" style="height:{{ $bins->has($i)?min(100,max(1,$bins[$i])):0 }}%" title="{{ $bins->get($i,'—') }}%"></div>
                    @endfor
                </div>
                <div class="line muted"><span>−{{ $period }} h</span><span>{{ __('Peak') }} · {{ $bins->max() }}%</span><span>{{ $samples->last()->sampled }} UTC</span></div>
            @endif
            <details class="space-y-3" wire:ignore.self><summary>{{ __('Version history') }} · v{{ $versions['revision'] }}</summary>
                @php($changesets=[$versions,...($versions['history']??[])])
                @foreach($changesets as $idx=>$revision)
                    <div class="space-y-2 border-t border-current/10 pt-3">
                        <b>v{{ $revision['revision'] }} · {{ $revision['updated']??__('Initial settings') }}</b>
                        <small>{{ $revision['operation']??'' }} {{ isset($revision['actor'])?'#'.$revision['actor']:'' }}</small>
                        @if(isset($changesets[$idx+1]))
                            @include('account.settings-diff',['changes'=>\App\AgentSettings::diff($changesets[$idx+1]['values'],$revision['values'])])
                        @endif
                    </div>
                @endforeach
            </details>
        </section>
    </div>
    <section class="card space-y-3">
        <h2><flux:icon.signal class="cue green"/>{{ __('Source diagnostics') }}</h2>
        @foreach($routes as $route)
            @php($health=json_decode($route->health??'{}',true))
            <div class="line flex-wrap border-t border-current/10 pt-3" wire:key="probe-{{ $route->id }}">
                <b class="wrap-anywhere">{{ $route->source }}</b>
                @if(($health['probe']??0)<$route->probe)
                    <span wire:poll.visible.15s>{{ __('Waiting for agent') }}</span>
                @else
                    <span class="muted">{{ __($health['status']??'Unknown') }} · {{ __('Queued logs') }} {{ $health['queued']??'—' }}</span>
                @endif
                <button class="btn" wire:click="probe({{ $route->id }})" @disabled(!$route->enabled)>{{ __('Run diagnostics') }}</button>
            </div>
            @if(($health['status']??null)==='denied')<p class="text-amber-500">{{ __('Check the service account permissions on this source.') }}</p>@endif
        @endforeach
    </section>
    @endif
</div>
