<section class="card space-y-3">
<h2><flux:icon.user-group class="cue green"/>{{ __('Access groups') }} · {{ $groups->count() }}</h2>
<p class="muted">{{ __('Choose a role for each application. The highest role across groups and direct access wins.') }}</p>
<div class="flex flex-wrap gap-2">
<button class="btn {{ !$groupId?'primary':'' }}" wire:click="edit">+ {{ __('New group') }}</button>
@foreach($groups as $group)
<button wire:key="group-{{ $group->id }}" class="btn {{ $groupId===$group->id?'primary':'' }}" wire:click="edit({{ $group->id }})">{{ $group->name }}</button>
@endforeach
</div>
<form wire:key="edit-group-{{ $groupId }}-{{ $revision }}" wire:submit="save" class="space-y-3">
<input wire:model="name" class="ctrl w-full" required maxlength="80" placeholder="{{ __('Group name') }}" aria-label="{{ __('Group name') }}">
<div class="grid md:grid-cols-2 gap-4">
<div x-data="{q:''}" class="min-w-0 space-y-2"><b>{{ __('Members') }}</b>
<input type="search" class="ctrl w-full" x-model="q" placeholder="{{ __('Search users') }}" aria-label="{{ __('Search users') }}">
<div class="max-h-56 overflow-auto">
@foreach($accounts as $account)
<label class="line break-all" data-search="{{ mb_strtolower($account->name.' '.$account->email) }}" x-show="$el.dataset.search.includes(q.trim().toLowerCase())">
<input type="checkbox" wire:model="people" value="{{ $account->id }}">{{ $account->email }} {{ $account->suspended?__('Suspended'):'' }}</label>
@endforeach
</div></div>
<div class="min-w-0 space-y-2"><b>{{ __('Applications') }}</b>
<div class="max-h-72 overflow-auto">
@foreach($applications as $id=>$app)
<label class="line flex-wrap gap-2 break-all">{{ $app }}
<select class="ctrl max-w-full" wire:model="roles.{{ $id }}"><option value="">{{ __('No access') }}</option><x-role-options selected="none"/></select></label>
@endforeach
</div></div></div>
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<div class="flex flex-wrap gap-2"><button class="btn primary">{{ __('Save group') }}</button>
@if($groupId)<x-confirm :message="__('Delete this group and revoke its grants?')" action="$wire.deleteGroup()">{{ __('Delete group') }}</x-confirm>@endif</div>
</form>
</section>
