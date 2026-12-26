@php($id=$selected->issue_id)
<section class="incident space-y-4">
<div class="line flex-wrap">
<h2><flux:icon.exclamation-triangle class="cue gold"/>Incident #{{ $id }}</h2>
<div class="flex items-center gap-3">
@if($selected->regression)<b class="text-rose-500">{{ __('Regression') }}</b>@endif
<span class="state {{ $selected->status }}">{{ $states[$selected->status] }}</span>
@if($selected->muted_until)<time>{{ $selected->muted_until }} UTC</time>@endif
</div>
</div>
@if(!$current)
<x-link class="btn" :href="'/'.$selected->project_id.'?incident='.$id">{{ __('Open the application to manage this group') }} →</x-link>
@else
@if($access!=='reader')
<div class="flex flex-wrap gap-2">
@foreach(['working'=>__('In progress'),'resolved'=>__('Resolve'),'waiting'=>__('Resolve in next release'),'open'=>__('Reopen')] as $state=>$action)
@if($selected->status!==$state)<button class="btn {{ $state==='resolved'?'primary':'' }}" wire:click="change({{ $id }},'{{ $state }}')">{{ $action }}</button>@endif
@endforeach
<details><summary class="btn">{{ __('Ignore') }} ▾</summary>
<div class="flex gap-2 flex-wrap mt-2">
@foreach([1,24,168] as $hours)
<button class="btn" wire:click="change({{ $id }},'ignored',{{ $hours }})">{{ $hours===168?__('7 days'):$hours.' h' }}</button>
@endforeach
<button class="btn" wire:click="change({{ $id }},'ignored')">{{ __('Indefinitely') }}</button>
</div></details>
</div>
<label class="flex items-center gap-3">{{ __('Assigned to') }}
<select class="ctrl" wire:change="assign({{ $id }}, $event.target.value || null)">
<option value="">{{ __('Unassigned') }}</option>
@foreach($people as $person=>$name)<option value="{{ $person }}" @selected($selected->assignee===$person)>{{ $name }}</option>@endforeach
</select></label>
@endif
<div class="flex flex-wrap gap-2 items-center">
<b>Tickets</b>
@foreach($tickets as $ticket)
@php($label=\App\Tickets::DRIVERS[$ticket->driver])
@if($ticket->state==='created')
@if($ticket->url)
<a href="https://{{ substr($ticket->url,8) }}" target="_blank" rel="noopener noreferrer" class="btn">{{ $label }} #{{ $ticket->reference }} <flux:icon.arrow-up-right class="inline-block size-3.5 shrink-0 align-middle" aria-hidden="true"/></a>
@else<span>{{ $label }} #{{ $ticket->reference }}</span>@endif
@else
<span class="muted">{{ $label }} · {{ $ticket->state==='pending'?__('Pending'):__('Verify creation') }}</span>
@if($access==='admin' && ($ticket->state==='uncertain' || $ticket->created_at<now()->subMinutes(5)->toDateTimeString()))
<x-confirm :message="__('Have you checked that no ticket was created?')" action="$wire.resetTicket({{ $id }},'{{ $ticket->driver }}')">{{ __('Allow retry') }}</x-confirm>
@endif
@endif
@endforeach
@if($access!=='reader')
@foreach($drivers as $driver=>$destination)
@if(!isset($tickets[$driver]))
<x-confirm :message="__('Send incident number, severity and internal link to :tool?', ['tool'=>$destination['label']])" action="$wire.ticket({{ $id }},'{{ $driver }}','{{ $destination['revision'] }}')">+ {{ \App\Tickets::DRIVERS[$driver] }}</x-confirm>
@endif
@endforeach
@if(auth()->user()->admin)<x-link href="/admin/tickets" class="muted">{{ __('Configure') }} →</x-link>@endif
@endif
</div>
@if($access!=='reader')
<form wire:submit="comment({{ $id }})" class="flex flex-wrap gap-2">
<input required class="ctrl grow min-w-0" wire:model="note" maxlength="2000" aria-label="{{ __('Internal comment') }}" placeholder="{{ __('Internal comment') }}">
<button class="btn">{{ __('Comment') }}</button></form>
@endif
<details open><summary>{{ __('Incident history') }}</summary>
<div class="incident-history">
@foreach($history as $entry)
<div data-action="{{ $entry->action }}" class="person flex flex-wrap gap-2" wire:key="history-{{ $entry->id }}">
<time class="muted">{{ $entry->created_at }}</time>
<b>{{ $entry->name ?: ($entry->user_id?'#'.$entry->user_id:__('System')) }}</b>
<span>{{ $states[$entry->action]??__($entry->action) }}</span>
<span class="break-all">{{ $entry->note }}</span>
</div>
@endforeach
</div></details>
@endif
</section>
