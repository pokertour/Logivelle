<div>
@if($errors->any())<p role="alert" class="text-red-500">{{ $errors->first() }}</p>@endif
@if(auth()->user()->admin)
<details class="mt-4"><summary class="nav"><flux:icon.plus-circle class="size-5"/>{{ __('New application') }}</summary>
<form class="space-y-2 mt-3" wire:submit="create"><input class="ctrl w-full" aria-label="{{ __('Application name') }}" placeholder="{{ __('Application name') }}" wire:model="name" required><button class="btn primary">{{ __('Create') }}</button></form></details>
@endif
@if(auth()->user()->admin)
<details class="mt-2"><summary class="nav"><flux:icon.user-plus class="size-5"/>{{ __('Create account') }}</summary>
<form class="space-y-2" x-data="{pw:''}" x-on:submit.prevent="$wire.registerAccount(pw);pw=''">
<input class="ctrl w-full" type="email" placeholder="E-mail" wire:model="account" required>
<input class="ctrl w-full" type="password" x-model="pw" autocomplete="new-password" placeholder="{{ __('At least 12 characters') }}" minlength="12" required>
<button class="btn">{{ __('Create account') }}</button>
@if(session('created'))<p>{{ __('Account created') }}</p>@endif
</form></details>
@endif
<details class="mt-2"><summary class="nav"><flux:icon.key class="size-5"/>{{ __('Password') }}</summary>
<form class="space-y-2" x-data="{old:'',pw:''}" x-on:submit.prevent="$wire.password(old,pw);old='';pw=''">
<input class="ctrl w-full" type="password" x-model="old" autocomplete="current-password" placeholder="{{ __('Current password') }}" required>
<input class="ctrl w-full" type="password" x-model="pw" autocomplete="new-password" placeholder="{{ __('At least 12 characters') }}" minlength="12" required>
<button class="btn">{{ __('Change') }}</button>
@if(session('changed'))<p>{{ __('Password changed') }}</p>@endif
</form></details>
</div>
