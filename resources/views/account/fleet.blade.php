<section class="card space-y-3">
<div class="line flex-wrap"><h2>{{ __('Agent updates') }} · {{ $release['version']??'—' }}</h2>
<form method="post" action="/admin/agents/deploy">@csrf<button class="btn" name="action" value="check">{{ __('Check now') }}</button></form></div>
@if(empty($release['bundle']))<p class="muted">{{ __('No signed update available') }}</p>@endif
<form action="/admin/agents/deploy" method="post" class="space-y-3">@csrf
<input type="hidden" name="action" value="deploy">
@foreach($agents as $agent)
<label class="line flex-wrap gap-2"><span><input type="checkbox" name="ids[]" value="{{ $agent->id }}" @disabled(!$agent->updater)> {{ $agent->name }}</span>
<span class="muted">{{ $agent->version??'—' }} · {{ $agent->updater?__($agent->policy):__('Updater not configured') }}</span></label>
@endforeach
<x-confirm :message="__('Deploy the signed version to selected agents?')">{{ __('Update selected agents') }}</x-confirm>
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
