<div class="space-y-2">
<button class="btn" wire:click="$toggle('expanded')" aria-expanded="{{ $expanded?'true':'false' }}"><flux:icon.clock class="cue blue"/>{{ $expanded?__('Hide context'):__('View context') }}</button>
@if($window)
<div class="line flex-wrap gap-2"><label><input type="checkbox" wire:model.live="all"> {{ __('All streams') }}</label>
<select class="ctrl" aria-label="{{ __('Events on each side') }}" wire:model.live="size">@foreach([5,10,25] as $n)<option value="{{ $n }}">± {{ $n }}</option>@endforeach</select></div>
@foreach($window as $side=>$items)
@if($side==='after')<div class="p-2 text-center font-mono text-emerald-500">── #{{ $event }} · {{ __('Selected event') }} ──</div>@endif
@foreach($items as $item)
<button type="button" class="window-event" wire:key="near-{{ $item['id'] }}" wire:click="$parent.$set('detail',{{ $item['id'] }})"><small class="muted">{{ $item['received'] }} UTC · {{ $item['stream'] }}</small><br><span class="badge {{ $item['level'] }}">{{ $item['level'] }}</span> {{ $item['message'] }}</button>
@endforeach
@endforeach
@endif
</div>
