<div x-data="{tab:'streams', term:''}" class="space-y-4">
@if($access==='admin')
<div class="stream-tabs" role="group" aria-label="{{ __('Settings') }}">
@foreach(['streams'=>__('Data streams'),'members'=>__('Members'),'defaults'=>__('Retention and alerts')] as $tab=>$label)
<button type="button" :aria-pressed="tab==='{{ $tab }}'" @click="tab='{{ $tab }}'">{{ $label }}</button>
@endforeach
</div>
@endif
<section x-show="tab==='streams'" class="card space-y-4">
<div class="line flex-wrap gap-3"><h2><flux:icon.signal class="cue green"/>{{ __('Data streams') }} · {{ $streams->count() }}</h2>
@if($access!=='reader')
<button class="btn primary" wire:click="openStream"><flux:icon.plus class="size-4"/>{{ __('Add stream') }}</button>
@endif
</div>
@if($streams->count()>1)
<input class="ctrl w-full" type="search" x-model="term" placeholder="{{ __('Find a stream') }}" aria-label="{{ __('Find a stream') }}">
@endif
@foreach($streams as $s)
<div class="line settings-stream" data-name="{{ $s->name }}" x-show="$el.dataset.name.toLowerCase().includes(term.trim().toLowerCase())" wire:key="settings-stream-{{ $s->id }}">
@if($s->deleting)
<b>{{ $s->name }}</b><span class="muted">{{ __('Archive cleanup pending') }}</span>
@else
<div class="stream-title"><b>{{ $s->name }}</b>
<div class="stream-badges">
<span>{{ $s->agents_only ? __('Agent') : ($s->api_only ? 'API' : 'API + '.__('Agent')) }}</span>
<span>{{ ['standard'=>'Standard','signed'=>'Ed25519','strict'=>'Ed25519 + mTLS','hybrid'=>__('Hybrid'),'hybrid_strict'=>__('Hybrid').' + mTLS'][$s->ingest_mode] }}</span>
<span>{{ __('Text parser') }} · {{ $s->parser_id ? ($formats[$s->parser_id] ?? __('Custom parsers')) : ($labels[$s->preset] ?? ucfirst($s->preset ?: __('Default'))) }}</span>
<span>{{ __('Retention') }} · {{ $s->retention_hours ?? $current->days*24 }} h{{ $s->retention_hours ? '' : ' · '.__('Inherited') }}</span>
</div>
@if(!$s->agents_only)<p class="muted">{{ $s->active?__('Active key'):($s->key_expires_at?__('Expired'):__('No key')) }} @if($s->key_expires_at) · {{ $s->key_expires_at }} UTC @endif · {{ __('Last heartbeat') }} {{ $s->heartbeat??'—' }}</p>@endif</div>
<div class="stream-actions"><x-link class="btn" :href="'/'.$project.'/integrations/'.$s->id">{{ __('Integrations') }}</x-link>
@if($access==='admin')
<button class="btn" wire:click="openStream({{ $s->id }})"><flux:icon.pencil-square class="size-4"/>{{ __('Edit') }}</button>
<x-link class="btn" :href="'/'.$project.'/pipeline?source='.$s->id.'&studio=1#studio'"><flux:icon.code-bracket class="size-4"/>{{ __('Test parser') }}</x-link>
<details class="stream-more">
<summary>{{ __('Keys and deletion') }}</summary>
<div class="flex flex-wrap items-center gap-2 mt-3">
@if(!$s->agents_only)<p class="muted w-full">{{ __('Each stream has a dedicated key. Rotating it immediately revokes the previous key.') }}</p>@endif
@if(!$s->agents_only)
<x-confirm :message="__('Create a key and revoke the previous one?')" action="$wire.rotate({{ $s->id }})">{{ $s->active?__('Rotate'):__('Create key') }}</x-confirm>
@if($s->active)<x-confirm :message="__('Revoke key?')" action="key=''; $wire.rotate({{ $s->id }},true)">{{ __('Revoke') }}</x-confirm>@endif
@endif
<x-confirm :phrase="$s->name" :message="__('Permanently delete this stream, its key, logs, archives, incidents, monitors and deployments? Type :name to confirm.', ['name'=>$s->name])" action="key=''; $wire.deleteStream({{ $s->id }}, typed)"><span class="text-red-500">{{ __('Delete stream') }}</span></x-confirm>
</div></details>
@endif
</div>
@endif</div>
@endforeach
<div x-show="key" class="space-y-2">{{ __('Copy this key now. It will not be shown again.') }}<pre x-text="key"></pre><button class="btn" x-on:click="key=''">{{ __('Hide') }}</button></div>
</section>
@if($access==='admin')
<section x-cloak x-show="tab==='members'" class="card space-y-4"><h2><flux:icon.user-group class="cue blue"/>{{ __('Members') }}</h2><p class="muted">{{ __('Assign an existing account a role for this application only.') }}</p>
@foreach($members as $m)<div class="line flex-wrap break-all">{{ $m->email }} · {{ ['admin'=>__('Administrator'),'developer'=>__('Developer'),'reader'=>__('Reader')][$m->role] }} @if(($direct[$m->user_id]??null)!==$m->role)<span class="muted">{{ __('Via group') }}</span>@endif
@if(isset($direct[$m->user_id]))<x-confirm :message="__('Remove direct access?')" action="$wire.remove({{ $m->user_id }})">{{ __('Remove direct access') }}</x-confirm>@endif</div>@endforeach
<form wire:submit="member" class="line"><input class="ctrl grow" type="email" wire:model.live.debounce.300ms="email" list="member-emails" placeholder="{{ __('Existing account email') }}" required>
<datalist id="member-emails">@foreach($suggestions as $address)<option value="{{ $address }}"></option>@endforeach</datalist>
<select class="ctrl" wire:model="role"><option value="reader">{{ __('Reader') }}</option><option value="developer">{{ __('Developer') }}</option><option value="admin">{{ __('Administrator') }}</option></select>
<button class="btn primary">{{ __('Assign role') }}</button></form></section>
<div x-cloak x-show="tab==='defaults'" class="space-y-5">
<form class="card space-y-4" wire:submit="settings"><h2><flux:icon.clock class="cue gold"/>{{ __('Retention and alerts') }}</h2>
<flux:input type="number" min="1" max="1000000" label="{{ __('Events per minute') }}" wire:model="quota"/>
<flux:input type="number" min="1" max="3650"  label="{{ __('Days before automatic deletion') }}" wire:model="days"/>
<label class="block">{{ __('Minimum incident level') }}
<select class="ctrl" wire:model="incidentRank">@foreach(\App\Operations::LEVELS as $rank=>$level)<option value="{{ $rank }}">{{ $level }}</option>@endforeach</select></label>
<flux:input type="number" min="0" max="3650" label="{{ __('Auto-resolve after inactive days (0 disables)') }}" wire:model="resolveDays"/>
<flux:input type="email" label="{{ __('Alert recipient (optional)') }}" wire:model="alert"/>
<button class="btn primary">{{ __('Save') }}</button> </form>
<x-confirm :message="__('Delete all events for this application? Type PURGE')" action="$wire.purge()" :phrase="app()->isLocale('fr')?'PURGER':'PURGE'">{{ __('Purge events') }}</x-confirm>
</div>
@endif
</div>
