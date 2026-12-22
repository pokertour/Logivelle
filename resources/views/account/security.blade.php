<x-preferences>
@php($user=auth()->user())
@php($required=$user->admin && \App\Security::policy()->admin_mfa)
@if($required)<p class="muted">{{ __('Two-factor authentication is required for administrators.') }}</p>@endif
<section class="card verification">
<div class="shield"><flux:icon.shield-check class="size-7"/></div>
<h2>{{ __('Two-factor authentication') }}</h2>
<span class="state {{ $user->hasEnabledTwoFactorAuthentication()?'resolved':'ignored' }}">{{ $user->hasEnabledTwoFactorAuthentication()?__('Enabled'):__('Disabled') }}</span>
@if(!$user->two_factor_secret)
<p class="muted">{{ __('Use an authenticator app to protect password and SSO sign-ins.') }}</p>
<form action="{{ route('two-factor.enable') }}" method="post">@csrf<button class="btn primary">{{ __('Set up 2FA') }}</button></form>
@else
@if(!$user->hasEnabledTwoFactorAuthentication())
<p class="muted">{{ __('Scan this QR code, then enter the six-digit code.') }}</p>
<div class="qr-block">{!! $user->twoFactorQrCodeSvg() !!}</div>
<form action="{{ route('two-factor.confirm') }}" method="post" class="otp-form">@csrf
<input aria-label="{{ __('Authenticator code') }}" class="ctrl otp" name="code" maxlength="6" required inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}">
<button class="btn primary">{{ __('Confirm') }}</button></form>
@else
<details @if(session('status')) open @endif><summary>{{ __('Recovery codes') }}</summary>
<p class="muted">{{ __('Store these one-time codes offline. Regenerating invalidates previous codes.') }}</p>
<ul class="recovery-grid">@foreach($user->recoveryCodes() as $code)<li>{{ $code }}</li>@endforeach</ul>
<form action="{{ route('two-factor.regenerate-recovery-codes') }}" method="post">@csrf<button class="btn">{{ __('Regenerate codes') }}</button></form>
</details>
@endif
@if(!$required || !$user->hasEnabledTwoFactorAuthentication())
<form action="{{ route('two-factor.disable') }}" method="post">@csrf @method('DELETE')
<button class="btn disable-factor">{{ $user->hasEnabledTwoFactorAuthentication()?__('Disable 2FA'):__('Cancel') }}</button></form>
@endif
@endif
</section>
<section class="card space-y-4"><h2><flux:icon.link class="cue green"/>{{ __('Linked accounts') }}</h2>
@forelse($providers->filter(fn($p)=>$p->enabled||$linked->contains($p->id)) as $p)
<div class="line"><b>{{ $p->driver==='github'?'GitHub':'OpenID Connect' }}</b>
<form method="post" action="/identity/{{ $p->driver }}">@csrf
@if($linked->contains($p->id)) @method('DELETE') <button class="btn">{{ __('Unlink') }}</button>
@else <button class="btn">{{ __('Link account') }}</button>@endif
</form></div>
@empty <p class="muted">{{ __('No provider enabled.') }}</p>@endforelse
</section>
</x-preferences>
