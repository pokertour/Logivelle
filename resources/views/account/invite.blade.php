<x-preferences>
<form method="post" action="/invite/{{ $token }}" class="card space-y-4 max-w-md mx-auto">@csrf
<h1>{{ __('Create account') }}</h1>
<p class="muted break-all">{{ $invitation->email }}</p>
<label>{{ __('Name') }}<input class="ctrl" name="name" autocomplete="name" maxlength="80" required value="{{ old('name') }}"></label>
<label>{{ __('Password') }} · {{ __('At least 12 characters') }}<input class="ctrl" type="password" name="password" autocomplete="new-password" minlength="12" maxlength="72" required></label>
<label>{{ __('Confirm your password') }}<input class="ctrl" type="password" name="password_confirmation" autocomplete="new-password" required></label>
<button class="btn primary">{{ __('Create account') }}</button>
</form>
</x-preferences>
