<div class="space-y-4" data-panel>
<div class="space-y-5">
<div class="line flex-wrap"><h2>{{ __('Instance health') }}</h2><button type="button" class="btn" wire:click="$refresh" wire:loading.attr="disabled">{{ __('Refresh') }} · {{ now()->format('H:i:s') }} UTC</button></div>
@if(!$last || $last < now()->subMinutes(3)->timestamp)
<p class="panel p-4">{{ __('No recent scheduler heartbeat. Check the scheduler and shared cache.') }}</p>
@endif
<div class="vitals">
@foreach($metrics as $label=>$value)
<div><small>{{ __($label) }}</small><strong>{{ $value }}</strong></div>
@endforeach
</div>
<h2>{{ __('Requests without an identified stream · 24 h') }}</h2>
<x-http-counts :counts="$counts"/>
<p class="muted">{{ __('Requests blocked before Laravel are invisible here. Check your reverse proxy.') }}</p>
</div>
</div>
