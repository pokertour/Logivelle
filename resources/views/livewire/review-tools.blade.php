<div class="review-tools" wire:key="review-{{ $source }}">
<details wire:ignore.self class="card space-y-3">
<summary><flux:icon.sparkles class="cue green"/>{{ __('Suggest routes') }}</summary>
<p class="muted">{{ __('Analyze the latest 1,000 retained events locally. No external service receives your logs.') }}</p>
<button class="btn" wire:click="analyze" wire:loading.attr="disabled">{{ __('Analyze sample') }}</button>
@if($analysis!==null)
@forelse($analysis as $label=>$n)
<div class="line"><span>{{ __($label) }}</span><b>{{ $n }} · {{ round($n*100/array_sum($analysis),1) }}%</b></div>
@empty <p>{{ __('No events') }}</p> @endforelse
@if(array_intersect_key($analysis,\App\LogPolicy::suggestions()))
<p class="muted">{{ __('Creates missing streams immediately. Review your draft before publishing. Start with an empty rule list.') }}</p>
<button class="btn" wire:click="suggest" @disabled(count($rules)>0)>{{ __('Create streams and draft') }}</button>
@endif
@endif
</details>
<details wire:ignore.self class="card space-y-3">
<summary><flux:icon.funnel class="cue blue"/>{{ __('Exclude noise') }}</summary>
<p class="muted">{{ __('Applies on publication. Errors, exceptions and HTTP 5xx are always kept by this filter.') }}</p>
@foreach(['health'=>'Health checks','icon'=>'Favicon requests','debug'=>'Debug messages'] as $key=>$label)
<label class="flex items-center gap-2"><input type="checkbox" wire:model.live="policy.{{ $key }}">{{ __($label) }}</label>
@endforeach
<label class="block">{{ __('HTTP 200 to keep (%)') }}<input class="ctrl" type="number" min="0" max="100" wire:model.blur="policy.percent"></label>
<label class="block">{{ __('Exclude message by regex') }}<input class="ctrl" maxlength="200" wire:model.blur="policy.pattern" placeholder="^Heartbeat$"></label>
</details>
<details wire:ignore.self class="card space-y-3" @if($job) open @endif>
<summary><flux:icon.arrow-path class="cue green"/>{{ __('Reprocess history') }}</summary>
<p class="muted">{{ __('Up to 500 events. Uses the published configuration. No exclusions, copies or incident notifications.') }}</p>
@foreach(['from'=>'From','to'=>'To'] as $key=>$label)<label class="block">{{ __($label) }} · UTC<input class="ctrl" type="datetime-local" wire:model.change="{{ $key }}"></label>@endforeach
<select class="ctrl" wire:model.change="mode" aria-label="{{ __('Operation') }}">
@foreach(['parse'=>'Reparse raw lines','route'=>'Route stored events','both'=>'Reparse then route'] as $key=>$label)<option value="{{ $key }}">{{ __($label) }}</option>@endforeach
</select>
<button class="btn" wire:click="simulate" wire:loading.attr="disabled">{{ __('Simulate') }}</button>
@error('period')<p role="alert">{{ $message }}</p>@enderror
@if($job)
@php($plan=json_decode($job->summary,true))
<div class="space-y-2" @if($job->state==='queued') wire:poll.15s @endif>
<strong>#{{ $job->id }} · {{ __($job->state) }} · v{{ $job->version }}</strong>
<p class="muted">{{ $plan['from'] }} → {{ $plan['to'] }} UTC</p>
@foreach($plan['counts'] as $label=>$n)<div class="line"><span>{{ __($label) }}</span><b>{{ $n }}</b></div>@endforeach
@foreach($plan['targets'] as $id=>$n)<div class="line"><span>→ {{ $streams->get($id)?->name ?? __('Unavailable') }}</span><b>{{ $n }}</b></div>@endforeach
<p>{{ __('Estimated JSON') }} · {{ number_format($plan['bytes']) }} B</p>
@if($job->state==='preview' && $plan['targets'])
<p class="muted">{{ __('Updates events in place. Back up first. Destination retention applies.') }}</p>
<button class="btn primary" wire:click="queueReplay" wire:loading.attr="disabled">{{ __('Apply in background') }}</button>
@elseif($job->state!=='preview')
<p>{{ __('Updated') }} · {{ $job->processed }} / {{ array_sum($plan['targets']) }} · {{ __('Skipped') }} · {{ $job->skipped }}</p>
@endif
</div>
@endif
</details>
</div>
