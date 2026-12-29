<div class="content mailbox" wire:poll.visible.30s>
    <div class="line flex-wrap gap-3">
        <h1><flux:icon.inbox class="cue green"/>{{ __('Inbox') }}</h1>
        <x-link href="/notifications" class="btn"><flux:icon.adjustments-horizontal class="size-4"/>{{ __('Notification channels') }}</x-link>
    </div>
    <div class="flex flex-wrap gap-2 mt-3">
        <button class="btn" wire:click="$toggle('showHistory')" aria-expanded="{{ $showHistory?'true':'false' }}"><flux:icon.clock class="size-4"/>{{ __('Delivery history') }}</button>
        <details class="grow">
            <summary class="btn w-fit">{{ __('Quiet hours') }} · UTC {{ auth()->user()->quiet_start }} {{ auth()->user()->quiet_end }}</summary>
            <form class="card flex flex-wrap items-end gap-3 mt-2" x-data="{start:@js(auth()->user()->quiet_start ?? ''),end:@js(auth()->user()->quiet_end ?? '')}" @submit.prevent="$wire.quiet(start,end)">
                <p class="muted w-full">{{ __('Silence personal channels daily. Inbox items remain available. No catch-up messages.') }}</p>
                <label>{{ __('Start') }}<input class="ctrl" type="time" required x-model="start"></label>
                <label>{{ __('End') }}<input class="ctrl" type="time" required x-model="end"></label>
                <button class="btn primary">{{ __('Save') }}</button>
                <button type="button" class="btn" @click="start=end='';$wire.quiet('','')">{{ __('Disable') }}</button>
            </form>
        </details>
    </div>
    @if($showHistory)
    <section class="card space-y-3">
        <h2>{{ __('Delivery history') }} · UTC</h2>
        @forelse($attempts as $attempt)
            <div class="line flex-wrap gap-2 border-b border-current/10 pb-2" wire:key="attempt-{{ $attempt->id }}">
                <span>{{ $projects[$attempt->project_id] }} · {{ explode(':',$attempt->channel)[0] }}</span>
                <span>{{ $attempt->test ? __('Test notification') : __($attempt->label) }} ×{{ $attempt->total }}</span>
                <time class="muted">{{ $attempt->created_at }}</time>
                <b class="{{ $attempt->result==='Sent'?'text-teal-500':'text-amber-500' }}">{{ __($attempt->result) }}</b>
                @if($attempt->result==='Failed' && !$attempt->agent)<button class="btn" wire:click="retry({{ $attempt->id }})">{{ __('Retry') }}</button>@endif
            </div>
        @empty
            <p class="muted">{{ __('No delivery attempts in the last 30 days.') }}</p>
        @endforelse
    </section>
    @endif
    @if($denied)
    <x-link class="btn w-fit" href="/admin/security"><flux:icon.exclamation-triangle class="size-4"/>{{ __('Ingestion requests rejected in the last hour') }} <flux:icon.arrow-up-right class="inline-block size-3.5 shrink-0 align-middle" aria-hidden="true"/></x-link>
    @endif
    <section class="panel mail-list">
        <div class="mail-toolbar">
            <div class="tabs">
                <button type="button" @class(['active'=>!$unread]) aria-pressed="{{ $unread?'false':'true' }}" wire:click="$set('unread',false)">{{ __('All') }}</button>
                <button type="button" @class(['active'=>$unread]) aria-pressed="{{ $unread?'true':'false' }}" wire:click="$set('unread',true)">{{ __('Unread') }} <span class="mail-count">{{ $count }}</span></button>
            </div>
            <select class="ctrl" aria-label="{{ __('Filter by source') }}" wire:model.live="scope">
                <option value="">{{ __('All sources') }}</option>
                @foreach($projects as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                @if(auth()->user()->admin)<option value="agents">{{ __('Instance agents') }}</option>@endif
            </select>
            <button type="button" class="mail-clear" wire:click="read" wire:loading.attr="disabled" @disabled(!$count)>
                <flux:icon.check class="size-4"/>{{ $scope===''?__('Mark all as read'):__('Mark this source as read') }}
            </button>
        </div>
        @php($day = null)
        @forelse($items as $item)
            @php($date = \Carbon\CarbonImmutable::parse($item->created_at, 'UTC')->locale(app()->getLocale()))
            @php($discovery = $item->source==='discovery')
            @php($agent = $discovery || $item->source==='agent')
            @php($done = $item->kind==='Monitor recovered' || ($agent && $item->description==='success'))
            @php($insight = in_array($item->kind, ['Volume spike','Volume drop','Repeated authentication failures'],true))
            @php($url = $agent ? '/admin/agents' : '/'.$item->project_id.($item->issue_id?'?incident='.$item->issue_id:($insight?'/insights':($item->kind==='Ingestion authentication alert'?'/pipeline':'/ops/monitors'))))
            @if(!$agent && in_array($item->kind, \App\Investigation::TYPES,true))
                @php($url = "/".$item->project_id."/investigation")
            @endif
            @if($day !== $date->toDateString())
                @php($day=$date->toDateString())
                <div class="mail-day" wire:key="day-{{ $day }}">{{ $date->isToday()?__('Today'):($date->isYesterday()?__('Yesterday'):$date->isoFormat('LL')) }} <span>UTC</span></div>
            @endif
            <article wire:key="mail-{{ $item->source }}-{{ $item->id }}" class="mail-entry {{ $item->read_at?'':'is-new' }}">
                <x-link :href="$url" class="mail-open">
                    <span class="mail-icon {{ $done?'ok':($agent?'host':($item->issue_id?'mail-icon-incident':'probe')) }}">
                        @if($done)<flux:icon.check-circle class="size-5"/>
                        @elseif($agent)<flux:icon.server class="size-5"/>
                        @elseif($item->issue_id)<flux:icon.exclamation-triangle class="size-5"/>
                        @else<flux:icon.signal class="size-5"/>@endif
                    </span>
                    <span class="mail-copy">
                        <span class="mail-title"><strong>{{ $agent && !$discovery ? ($item->kind==='update'?__('Agent update'):__('Agent restart')) : __($item->kind) }}</strong>
                            @if($item->issue_id)<code>#{{ $item->issue_id }}</code>@endif
                        </span>
                        <span class="mail-context"><b>{{ $item->name }}</b>@if($item->description) · {{ $agent && !$discovery?__($item->description):$item->description }}@endif</span>
                    </span>
                    <time datetime="{{ $date->toIso8601String() }}" title="{{ $item->created_at }} UTC">{{ $date->format('H:i') }}</time>
                </x-link>
                <button class="mail-toggle" type="button" wire:loading.attr="disabled"
                    wire:click="read({{ $item->id }}, {{ $agent?'true':'false' }}, {{ $item->read_at?'false':'true' }}, {{ $discovery?'true':'false' }})"
                    title="{{ $item->read_at?__('Mark as unread'):__('Mark as read') }}" aria-label="{{ $item->read_at?__('Mark as unread'):__('Mark as read') }}">
                    @if($item->read_at)<flux:icon.envelope class="size-4"/>@else<flux:icon.envelope-open class="size-4"/>@endif
                </button>
            </article>
        @empty
            <div class="mail-empty">
                <flux:icon.inbox class="size-8"/>
                <strong>{{ $unread?__('All caught up'):__('No notifications') }}</strong>
                @if($unread || $scope!=='')
                    <button class="btn" wire:click="clearFilters">{{ __('Show all notifications') }}</button>
                @else
                    <span>{{ __('New incidents and monitor changes will appear here.') }}</span>
                @endif
            </div>
        @endforelse
    </section>
    {{ $items->links() }}
</div>
