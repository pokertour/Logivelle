<section class="card space-y-4">
<h2><flux:icon.rocket-launch class="cue blue"/>{{ __('Deployments') }} · UTC</h2>
<details><summary>{{ __('Record a deployment') }}</summary>
<p class="muted">{{ __('Bearer example for standard direct streams. For signed deployments use the deployment path and exact body when signing.') }}</p>
<pre>POST /api/v1/deployments
Authorization: Bearer $LOGIVELLE_KEY
Content-Type: application/json

{"release":"1.0.0","environment":"production"}</pre></details>
@foreach($deploys as $d)
<div class="person line flex-wrap"><b>{{ $d->release_name }}</b><span>{{ $d->stream }} · {{ $d->environment }}</span><time class="muted">{{ $d->created_at }}</time></div>
@endforeach
</section>
<section class="card space-y-3">
<h2><flux:icon.tag class="cue blue"/>{{ __('Events by release') }}</h2><p class="muted">{{ __('Errors include critical and higher levels. Select a release to inspect retained events.') }}</p>
@forelse($releases as $version)
@php($query = sprintf('release:"%s" env:"%s"', $version->release_name, $version->environment))
<x-link class="person line flex-wrap" :href="'/'.$project.'/ops/tail?q='.rawurlencode($query)">
<b>{{ $version->release_name }} · {{ $version->environment }}</b>
<span>{{ __('Errors') }} · {{ $version->errors }} / {{ $version->total }} ({{ round(100*$version->errors/$version->total,1) }}%)</span>
<time class="muted">{{ $version->recent }} →</time>
</x-link>
@empty<p class="muted">{{ __('No events') }}</p>@endforelse
</section>
