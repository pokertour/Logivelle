<section class="card space-y-4"><h2>{{ __('Data streams') }}</h2><p class="muted">{{ __('Each stream has a dedicated key. Rotating it immediately revokes the previous key.') }}</p>
@foreach($streams as $s)
<div class="line"><div><b>{{ $s->name }}</b><p class="muted">{{ $s->active?__('Active key'):__('No key') }} · {{ __('Last heartbeat') }} {{ $s->heartbeat??'—' }}</p></div>
@if($access==='admin')
<div class="flex gap-2"><button class="btn" wire:confirm="{{ __('Create a key and revoke the previous one?') }}" wire:click="rotate({{ $s->id }})">{{ $s->active?__('Rotate'):__('Create key') }}</button>
@if($s->active)<button class="btn" wire:confirm="{{ __('Revoke key?') }}" x-on:click="key=''" wire:click="rotate({{ $s->id }},true)">{{ __('Revoke') }}</button>@endif</div>
@endif</div>
@endforeach
<div x-show="key" class="space-y-2">{{ __('Copy this key now. It will not be shown again.') }}<pre x-text="key"></pre><button class="btn" x-on:click="key=''">{{ __('Hide') }}</button></div>
@if($access!=='reader')
<form wire:submit="addStream" class="line"><input class="ctrl grow" placeholder="{{ __('Stream name') }}" wire:model="stream" required><button class="btn primary">{{ __('Add stream') }}</button></form>
@endif
</section>
@if($access==='admin')
<section class="card space-y-4"><h2>{{ __('Members') }}</h2><p class="muted">{{ __('Assign an existing account a role for this application only.') }}</p>
@foreach($members as $m)<div class="line">{{ $m->email }} · {{ ['admin'=>__('Administrator'),'developer'=>__('Developer'),'reader'=>__('Reader')][$m->role] }} <button class="btn" wire:confirm="{{ __('Remove this member?') }}" wire:click="remove({{ $m->user_id }})">{{ __('Remove') }}</button></div>@endforeach
<form wire:submit="member" class="line"><input class="ctrl grow" type="email" wire:model="email" placeholder="{{ __('Existing account email') }}" required>
<select class="ctrl" wire:model="role"><option value="reader">{{ __('Reader') }}</option><option value="developer">{{ __('Developer') }}</option><option value="admin">{{ __('Administrator') }}</option></select>
<button class="btn primary">{{ __('Assign role') }}</button></form></section>
<form class="card space-y-4" wire:submit="settings"><h2>{{ __('Retention and alerts') }}</h2>
<flux:input type="number" min="1" max="1000000" label="{{ __('Events per minute') }}" wire:model="quota"/>
<flux:input type="number" min="1" max="3650"  label="{{ __('Days before automatic deletion') }}" wire:model="days"/>
<flux:input type="email" label="{{ __('Alert recipient (optional)') }}" wire:model="alert"/>
<button class="btn primary">{{ __('Save') }}</button> @if(session('saved')) {{ __('Done') }} @endif</form>
<button class="btn text-rose-600" wire:confirm.prompt="{{ __('Delete all events for this application? Type PURGE') }}|{{ app()->isLocale('fr')?'PURGER':'PURGE' }}"  wire:click="purge">{{ __('Purge events') }}</button>
@if(session('purged')) {{ __('Purge complete') }} @endif
@endif
