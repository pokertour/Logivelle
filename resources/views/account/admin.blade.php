<div class="space-y-4" data-panel>
<section class="card space-y-3">
<h2><flux:icon.user-plus class="cue green"/>{{ __('Invite a user') }}</h2>
<p class="muted">{{ __('The recipient chooses a password. Links expire after 48 hours.') }}</p>
<form data-panel-form data-clear action="/admin/invitations" method="post" class="flex flex-wrap gap-2">@csrf
<input name="email" type="email" class="ctrl grow min-w-0" aria-label="{{ __('Email address') }}" placeholder="alex@example.org" required>
<fieldset class="w-full min-w-0"><legend class="muted">{{ __('Applications (optional) · one role for all selected applications') }}</legend>
<div class="flex flex-wrap gap-3 max-h-40 overflow-auto py-2">
@foreach($projects as $id=>$name)<label class="break-all"><input type="checkbox" name="project_ids[]" value="{{ $id }}"> {{ $name }}</label>@endforeach
</div></fieldset>
<select name="role" class="ctrl" aria-label="{{ __('Role') }}"><x-role-options/></select>
<button class="btn primary">{{ __('Invite') }}</button>
</form>
@if(session('invitation'))
<label>{{ __('Email delivery is off. Share this private link securely now.') }}
<input class="ctrl" readonly @click="$el.select()" value="{{ decrypt(session('invitation')) }}"></label>
@endif
</section>
@if($pending->isNotEmpty())
<section class="card space-y-4"><h2><flux:icon.envelope class="cue blue"/>{{ __('Invitations') }}</h2>
@foreach($pending as $invite)
<div class="line flex-wrap"><div class="min-w-0 break-all">{{ $invite->email }}
@php($names=$projects->only($destinations->get($invite->id,collect())->pluck('project_id')->push($invite->project_id)->filter()->all()))
@if($names->isNotEmpty())<p>{{ $names->implode(', ') }} · {{ __(['admin'=>'Application administrator','reader'=>'Reader','developer'=>'Developer'][$invite->role]) }}</p>@endif<p class="muted">{{ $invite->expires_at <= now()->toDateTimeString()?__('Expired'):__('Expires') }} · {{ $invite->expires_at }} UTC</p></div>
<form data-panel-form method="post" action="/admin/invitations/{{ $invite->id }}">@csrf @method('DELETE')
<x-confirm :message="__('Revoke invitation?')">{{ __('Revoke') }}</x-confirm>
</form></div>
@endforeach
</section>
@endif
<livewire:access-groups />
<section wire:key="directory" class="card" x-data="{query:''}">
<div class="line flex-wrap gap-3"><h2><flux:icon.users class="cue blue"/>{{ __('Users') }} · {{ $users->count() }}</h2>
<input type="search" class="ctrl" x-model="query" placeholder="{{ __('Search users') }}" aria-label="{{ __('Search users') }}"></div>
@foreach($users as $user)
<div class="person line flex-wrap gap-3" x-show="$el.dataset.search.includes(query.trim().toLowerCase())" data-search="{{ mb_strtolower($user->name.' '.$user->email) }}">
<div class="min-w-0 grow break-all"><b>{{ $user->name }}</b><p class="muted">{{ $user->email }}</p></div>
@if($user->two_factor_confirmed_at)<span class="muted">2FA</span>@endif
@if($user->suspended)<b class="state open">{{ __('Suspended') }}</b>@endif
<span class="state {{ $user->admin?'resolved':'' }}">{{ $user->admin?__('Administrator'):__('Member') }}</span>
<x-link class="btn" :href="$user->id===auth()->id()?'/profile':'/admin/users/'.$user->id">{{ $user->id===auth()->id()?__('My profile'):__('Manage') }}</x-link>
</div>
@endforeach
</section>
</div>
