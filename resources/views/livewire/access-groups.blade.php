<section class="card access-card">
<div class="access-bar">
<h2><flux:icon.user-group class="cue blue"/>{{ __('Access groups') }} <span class="access-total">{{ $groups->count() }}</span></h2>
@if(!$editing)
<button class="btn" wire:click="edit"><flux:icon.plus class="size-4"/>{{ __('New group') }}</button>
@endif
</div>
@if(!$editing)
@forelse($groups as $group)
<button wire:key="group-{{ $group->id }}" class="access-summary" wire:click="edit({{ $group->id }})">
<b>{{ $group->name }}</b><span>{{ __('Members') }} · {{ $group->members }}</span><span>{{ __('Applications') }} · {{ $group->apps }}</span>
<flux:icon.chevron-right class="size-4"/></button>
@empty
<p class="muted">{{ __('Give a team access to several applications with a separate role for each.') }}</p>
@endforelse
@else
<form wire:key="edit-group-{{ $groupId }}-{{ $revision }}" wire:submit="save" class="space-y-4">
<label>{{ __('Group name') }}<input wire:model="name" class="ctrl w-full" required maxlength="80" placeholder="{{ __('Group name') }}"></label>
<div class="access-panes">
@foreach(['members','apps'] as $side)
@php($membersSide=$side==='members')
@php($search=$membersSide?__('Search users'):__('Search applications'))
<div class="access-pane" x-data="{q:''}">
<h3>{{ $membersSide?__('Members'):__('Applications') }}
<span class="access-total" x-text="{{ $membersSide?'$wire.people.length':'Object.values($wire.roles).filter(Boolean).length' }}"></span></h3>
<input type="search" class="ctrl w-full" x-model="q" placeholder="{{ $search }}" aria-label="{{ $search }}">
<div class="access-list">
@if($membersSide)
@foreach($accounts as $account)
<label class="access-choice" data-search="{{ mb_strtolower($account->name.' '.$account->email) }}" x-show="$el.dataset.search.includes(q.trim().toLowerCase())">
<input type="checkbox" wire:model="people" value="{{ $account->id }}">
<span><strong>{{ $account->name }} {{ $account->suspended?__('Suspended'):'' }}</strong>@if($account->name!==$account->email)<small>{{ $account->email }}</small>@endif</span></label>
@endforeach
@else
@foreach($applications as $id=>$app)
<label class="access-role" data-search="{{ mb_strtolower($app) }}" x-show="$el.dataset.search.includes(q.trim().toLowerCase())">
<span>{{ $app }}</span><select class="ctrl" wire:model="roles.{{ $id }}"><option value="">{{ __('No access') }}</option><x-role-options selected="none"/></select></label>
@endforeach
@endif
</div></div>
@endforeach
</div>
<p class="muted">{{ __('Choose a role for each application. The highest role across groups and direct access wins.') }}</p>
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<div class="access-actions">
@if($groupId)<x-confirm :message="__('Delete this group and revoke its grants?')" action="$wire.deleteGroup()">{{ __('Delete group') }}</x-confirm>@endif
<button type="button" class="btn ml-auto" wire:click="$set('editing', false)">{{ __('Close') }}</button>
<button type="submit" class="btn primary">{{ __('Save group') }}</button>
</div>
</form>
@endif
</section>
