<section class="space-y-3 mt-4">
<div class="line flex-wrap gap-2">
<p class="muted">{{ !isset($release['version']) ? __('Check for a release first.') : (! \App\Fleet::hasProof($release) ? __('No signed update available') : __('Signed package available')) }}</p>
<form data-panel-form method="post" action="/admin/agents/deploy">@csrf<button class="btn" name="action" value="check">{{ __('Check now') }}</button></form></div>
@if(isset($release['version']) && ! \App\Fleet::hasProof($release))
<p>{{ __('This release requires the Linux installer or Docker. Remote updates require a signed package.') }}
<a class="underline" href="https://github.com/pokertour/Logivelle-Agent#managed-installation" target="_blank" rel="noopener noreferrer">{{ __('Installation guide') }} <flux:icon.arrow-up-right class="inline-block size-3.5 shrink-0 align-middle" aria-hidden="true"/></a></p>
@endif
@if($agents->contains(fn($item)=>! \App\Fleet::ready($item)))
<p class="muted">{{ __('Install Agent 0.5.0 or later once with the Linux installer or Docker. Future collector updates are verified automatically without a release key.') }}
<a class="underline" target="_blank" rel="noopener noreferrer" href="https://github.com/pokertour/Logivelle-Agent#host-setup">{{ __('Host setup') }} <flux:icon.arrow-up-right class="inline-block size-3.5 shrink-0 align-middle" aria-hidden="true"/></a></p>
@endif
<form data-panel-form action="/admin/agents/deploy" method="post" class="space-y-3" x-data="{chosen:[]}" @panel-saved="chosen=[]">@csrf
<input type="hidden" name="action" value="deploy">
@foreach($agents as $agent)
@php
$reason = match(true) {
    !$agent->version => __('Awaiting connection'),
    isset($release['version']) && !version_compare($release['version'],$agent->version,'>') => __('Up to date'),
    ! \App\Fleet::ready($agent) => __('Host upgrade required'),
    ! \App\Fleet::hasProof($release) => __('No signed update available'),
    $busy->contains($agent->id) => __('Operation pending'),
    default => null,
};
@endphp
<label class="fleet-choice"><span><input type="checkbox" name="ids[]" x-model="chosen" value="{{ $agent->id }}" @disabled($reason!==null)> {{ $agent->name }}</span>
<span class="muted">{{ $agent->version??'—' }} · {{ $reason??($agent->policy==='automatic'?__('Automatic updates'):__($agent->policy)) }}</span></label>
@endforeach
<div x-show="chosen.length" x-cloak><x-confirm :message="__('Deploy the signed version to selected agents?')">{{ __('Update selected agents') }}</x-confirm></div>
</form>
</section>
@if(count($history))
<details wire:ignore.self class="card space-y-3"><summary>{{ __('Deployment history') }}</summary>
@foreach($history as $job)
<div class="line flex-wrap gap-2"><b>{{ $job->name }} · {{ __($job->kind) }} {{ $job->target }}</b><span>{{ __($job->state) }} · {{ $job->updated_at }} UTC</span>
@if($job->state==='queued')<form data-panel-form action="/admin/agents/deploy" method="post">@csrf<input name="ids[]" type="hidden" value="{{ $job->agent_id }}"><button name="action" value="cancel" class="btn">{{ __('Cancel') }}</button></form>@endif
</div>
@endforeach
</details>
@endif
