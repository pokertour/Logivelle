@php($geo=\App\Instance::get('geo'))
<section class="card space-y-4">
<h2><flux:icon.globe-alt class="cue blue"/>GeoIP · MaxMind GeoLite2</h2>
<p class="muted">{{ __('Local lookups only. Select the IP field on each stream. Locations are approximate.') }}</p>
<div class="space-y-3" @if(!empty(\App\Instance::get('geo_pending')['requested'])) wire:poll.10s @endif>
@foreach(['City','ASN'] as $type)
@php($state=\App\Geo::status($type))
@php($last=\App\Instance::get('geo_'.$type))
<div class="border-b border-current/10 pb-3 space-y-1">
<div class="line flex-wrap"><b>GeoLite2 {{ $type }}</b>
<strong class="{{ isset($state['edition'])?'text-emerald-500':'text-amber-500' }}">{{ __($state['state']) }}
@if(isset($state['edition'])) · {{ __('Edition') }} {{ $state['edition'] }} @endif</strong></div>
<code class="muted text-xs break-all">{{ \App\Geo::path($type) }}</code>
@if($last)
    @if($last['status']==='Failed')
        <p class="text-amber-500">{{ __('Last update failed') }} · {{ $last['time'] }} UTC</p>
    @elseif(!isset($state['edition']))
        <p class="text-amber-500">{{ __('The scheduler reported a download, but this server cannot open the file. Check the shared volume and read permissions.') }}</p>
    @else
        <p class="muted">{{ __('Last automatic download') }} · {{ $last['time'] }} UTC</p>
    @endif
    @if(isset($last['root']) && $last['root']!==config('instance.geo'))
        <p class="text-amber-500 break-all">{{ __('Different scheduler directory') }} · {{ $last['root'] }}</p>
    @endif
@endif
</div>
@endforeach
@if(!empty(\App\Instance::get('geo_pending')['requested']))<p role="status">{{ __('Download queued') }}</p>@endif
<button type="button" class="btn" wire:click="$refresh">{{ __('Check files') }}</button>
</div>
<form data-panel-form method="post" class="space-y-3">@csrf
<label><input name="enabled" type="checkbox" @checked($geo['enabled']??false)> {{ __('Enable GeoIP') }}</label>
<label><input name="auto" type="checkbox" @checked($geo['auto']??false)> {{ __('Update after saving and every Monday at 03:20 UTC') }}</label>
<div class="grid gap-3 sm:grid-cols-2">
<label>{{ __('MaxMind account ID') }}<input name="account" class="ctrl w-full" value="{{ $geo['account']??'' }}"></label>
<label>{{ __('License key') }}<input class="ctrl w-full" type="password" name="license" autocomplete="new-password" placeholder="{{ empty($geo['license'])?'': '••••••••' }}"></label>
</div>
<button class="btn primary" name="action" value="geo">{{ __('Save') }}</button>
</form>
<details><summary>{{ __('Manual import') }}</summary>
<x-snippet label="Artisan" :code="'php artisan geo:import /tmp/GeoLite2-City.mmdb'.PHP_EOL.'php artisan geo:import /tmp/GeoLite2-ASN.mmdb'"/>
</details></section>
