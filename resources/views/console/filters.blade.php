<input class="ctrl grow" placeholder="{{ __('Search messages…') }}" title="level:error env:production status:500" aria-label="Message" maxlength="500" wire:model.live.debounce.400ms="search">
<input class="ctrl w-36" placeholder="{{ __('Environment') }}" aria-label="{{ __('Environment') }}" wire:model.live.debounce.400ms="env">
<select class="ctrl" aria-label="{{ __('Period') }}" wire:model.live="since"><option value="">{{ __('All time') }}</option><option value="1">1 h</option><option value="24">24 h</option><option value="168">{{ __('7 days') }}</option></select>
<select class="ctrl" aria-label="{{ __('Stream') }}"  wire:model.live="source"><option value="">{{ __('All streams') }}</option>@foreach($streams as $s)<option value="{{ $s->id }}">{{ $current?"":$projects->firstWhere("id",$s->project_id)->name." / " }}{{ $s->name }}</option>@endforeach</select>
<select class="ctrl" aria-label="{{ __('Level') }}" wire:model.live="level"><option value="">{{ __('Levels') }}</option>@foreach(explode(' ','debug info notice warning error critical alert emergency') as $l)<option>{{ $l }}</option>@endforeach</select>
@if($mode==='issues')
<select class="ctrl" aria-label="{{ __('Status') }}" wire:model.live="status"><option value="">{{ __('Statuses') }}</option><option value="working">{{ __('In progress') }}</option><option value="waiting">{{ __('Next release') }}</option><option value="open">{{ __('Open') }}</option><option value="resolved">{{ __('Resolved') }}</option><option value="ignored">{{ __('Ignored') }}</option></select>
@endif
