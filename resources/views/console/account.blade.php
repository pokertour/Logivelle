<div>
@if($errors->any())<p role="alert" class="text-red-500">{{ $errors->first() }}</p>@endif
@if($profile)
<section class="card space-y-4"><h2>{{ __('Password') }}</h2>
<form class="space-y-2" x-data="{old:'',pw:''}" x-on:submit.prevent="$wire.password(old,pw);old='';pw=''">
<input class="ctrl w-full" type="password" x-model="old" autocomplete="current-password" placeholder="{{ __('Current password') }}" required>
<input class="ctrl w-full" type="password" x-model="pw" autocomplete="new-password" placeholder="{{ __('At least :min characters', ['min'=>\App\Security::policy()->password_min]) }}" minlength="{{ \App\Security::policy()->password_min }}" required>
<button class="btn">{{ __('Change') }}</button>
</form></section>
@elseif(auth()->user()->admin)
<details class="mt-4"><summary class="nav"><flux:icon.plus-circle class="size-5"/>{{ __('New application') }}</summary>
<form class="space-y-2 mt-3" wire:submit="create"><input class="ctrl w-full" aria-label="{{ __('Application name') }}" placeholder="{{ __('Application name') }}" wire:model="name" required><button class="btn primary">{{ __('Create') }}</button></form></details>
@endif
</div>
