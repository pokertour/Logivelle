<x-preferences>
<form class="card space-y-4 max-w-md mx-auto" action="{{ route('two-factor.login.store') }}" method="post" x-data="{backup:false}">
@csrf
<h2><flux:icon.shield-check class="cue purple"/>{{ __('Two-factor authentication') }}</h2>
<label x-show="!backup">{{ __('Authenticator code') }}<input class="ctrl w-full" name="code" inputmode="numeric" pattern="[0-9]{6}" autocomplete="one-time-code" :disabled="backup" required autofocus></label>
<label x-cloak x-show="backup">{{ __('Recovery code') }}<input class="ctrl w-full" name="recovery_code" :disabled="!backup" required></label>
<button class="btn primary">{{ __('Continue') }}</button>
<button type="button" class="btn" @click="backup=!backup"><span x-show="!backup">{{ __('Use a recovery code') }}</span><span x-show="backup">{{ __('Use an authenticator') }}</span></button>
</form></x-preferences>
