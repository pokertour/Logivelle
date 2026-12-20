<section class="space-y-3 mt-4">
<div class="line flex-wrap gap-2">
<p class="muted">{{ !isset($release['version']) ? __('Check for a release first.') : (empty($release['bundle']) ? __('No signed update available') : __('Signed package available')) }}</p>
<form method="post" action="/admin/agents/deploy">@csrf<button class="btn" name="action" value="check">{{ __('Check now') }}</button></form></div>
@if(isset($release['version']) && empty($release['bundle']))
<p>{{ __('This release requires the Linux installer or Docker. Remote updates require a signed package.') }}
<a class="underline" href="https://github.com/pokertour/Logivelle-Agent#managed-installation" target="_blank" rel="noopener noreferrer">{{ __('Installation guide') }} ↗</a></p>
@endif
@if($agents->contains(fn($item)=>!$item->updater))
<p class="muted">{{ __('On the host, check OpenSSL and the trusted release.pub file, then restart the agent. Docker requires the updates override.') }}
<a class="underline" target="_blank" rel="noopener noreferrer" href="https://github.com/pokertour/Logivelle-Agent#host-setup">{{ __('Host setup') }} ↗</a></p>
@endif
<form action="/admin/agents/deploy" method="post" class="space-y-3" x-data="{chosen:[]}">@csrf
<input type="hidden" name="action" value="deploy">
@foreach($agents as $agent)
@php
$reason = match(true) {
    !$agent->version => __('Awaiting connection'),
    isset($release['version']) && !version_compare($release['version'],$agent->version,'>') => __('Up to date'),
    !$agent->updater => __('Updater not configured'),
    empty($release['bundle']) => __('No signed update available'),
    $busy->contains($agent->id) => __('Operation pending'),
    default => null,
};
@endphp
<label class="line flex-wrap gap-2"><span><input type="checkbox" name="ids[]" x-model="chosen" value="{{ $agent->id }}" @disabled($reason!==null)> {{ $agent->name }}</span>
<span class="muted">{{ $agent->version??'—' }} · {{ $reason??__($agent->policy) }}</span></label>
@endforeach
<div x-show="chosen.length" x-cloak><x-confirm :message="__('Deploy the signed version to selected agents?')">{{ __('Update selected agents') }}</x-confirm></div>
</form>
</section>
@if(count($history))
<details class="card space-y-3"><summary>{{ __('Deployment history') }}</summary>
@foreach($history as $job)
<div class="line flex-wrap gap-2"><b>{{ $job->name }} · {{ __($job->kind) }} {{ $job->target }}</b><span>{{ __($job->state) }} · {{ $job->updated_at }} UTC</span>
@if($job->state==='queued')<form action="/admin/agents/deploy" method="post">@csrf<input name="ids[]" type="hidden" value="{{ $job->agent_id }}"><button name="action" value="cancel" class="btn">{{ __('Cancel') }}</button></form>@endif
</div>
@endforeach
</details>
@endif
