<div wire:poll.30s>
<x-link class="nav" href="/inbox"><flux:icon.bell class="size-5"/>{{ __('Inbox') }}
@if($count)<b class="notice-count">{{ $count }}</b>@endif</x-link>
</div>
