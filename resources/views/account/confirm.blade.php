<x-preferences>
<form class="card space-y-4 max-w-md mx-auto account-prompt" action="{{ route('password.confirm.store') }}" method="post">
@csrf
<h2><flux:icon.lock-closed class="cue purple"/>{{ __('Confirm your password') }}</h2>
<p class="muted">{{ __('Enter your local password to manage security settings.') }}</p>
<input class="ctrl w-full" aria-label="{{ __('Password') }}" name="password" type="password" autocomplete="current-password" required autofocus>
<button class="btn primary w-full">{{ __('Continue') }}</button>
</form></x-preferences>
