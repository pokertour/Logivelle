@php($geo=\App\Instance::get('geo'))
<section class="card space-y-4">
<h2><flux:icon.globe-alt class="cue blue"/>GeoIP · MaxMind GeoLite2</h2>
<p class="muted">{{ __('Local lookups only. Select the IP field on each stream. Locations are approximate.') }}</p>
@foreach(['City','ASN'] as $type)
@php($db=\App\Geo::path($type))
@php($last=\App\Instance::get('geo_'.$type))
<div class="line"><b>{{ $type }}</b><span>{{ is_file($db)?gmdate('Y-m-d H:i',filemtime($db)).' UTC':__('Not installed') }}
@if($last) · {{ __($last['status']) }} {{ $last['time'] }} UTC @endif</span></div>
@endforeach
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
