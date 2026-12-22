<x-preferences>
<form method="post" action="/invite/{{ $token }}" class="card space-y-4 max-w-md mx-auto account-prompt">@csrf
<h1><flux:icon.user-circle class="cue green"/>{{ __('Create account') }}</h1>
<p class="muted break-all">{{ $invitation->email }}</p>
<label>{{ __('Name') }}<input class="ctrl" name="name" autocomplete="name" maxlength="80" required value="{{ old('name') }}"></label>
<label>{{ __('Password') }} · {{ __('At least :min characters', ['min'=>\App\Security::policy()->password_min]) }}<input class="ctrl" type="password" name="password" autocomplete="new-password" minlength="{{ \App\Security::policy()->password_min }}" maxlength="72" required></label>
<label>{{ __('Confirm your password') }}<input class="ctrl" type="password" name="password_confirmation" autocomplete="new-password" required></label>
<button class="btn primary w-full">{{ __('Create account') }}</button>
</form>
</x-preferences>
