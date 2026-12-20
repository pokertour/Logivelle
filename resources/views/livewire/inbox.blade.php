<div class="content space-y-5" wire:poll.30s>
<div class="line flex-wrap gap-3"><h1>{{ __('Inbox') }}</h1><x-link href="/notifications" class="btn">{{ __('Notification channels') }}</x-link></div>
<div class="line flex-wrap gap-3">
<label class="flex items-center gap-2"><input type="checkbox" wire:model.live="unread">{{ __('Unread only') }}</label>
<button class="btn" wire:click="read">{{ __('Mark all as read') }}</button>
</div>
<div class="card">
@foreach($jobs as $job)
<x-link class="notice-row" href="/admin/agents"><i class="fresh"></i><b>{{ $job->name }} · {{ __($job->kind) }} · {{ __($job->state) }}</b> {{ $job->updated_at }} UTC</x-link>
@endforeach
@forelse($items as $item)
<div class="notice-row" wire:key="notice-{{ $item->id }}">
<i class="{{ $item->read_at?'':'fresh' }}"></i>
<x-link class="min-w-0 grow" :href="'/'.$item->project_id.($item->issue_id?'?incident='.$item->issue_id:'/ops/monitors')">
<b>{{ __($item->kind) }} · {{ $item->issue_id?'#'.$item->issue_id:$item->monitor }}</b>
<div class="muted">{{ $item->name }} · {{ $item->created_at }} UTC</div>
</x-link>
@if(!$item->read_at)<button class="btn" wire:click="read({{ $item->id }})" title="{{ __('Mark as read') }}" aria-label="{{ __('Mark as read') }}"><flux:icon.check class="size-4"/></button>@endif
</div>
@empty
@if(!count($jobs))<p class="p-6 muted">{{ __('No notifications') }}</p>@endif
@endforelse
</div>
{{ $items->links() }}
</div>
