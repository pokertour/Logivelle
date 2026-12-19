<x-preferences>
@php($user=auth()->user())
<h1>{{ __('Security') }}</h1>
<section class="card space-y-4">
<div class="line"><h2>{{ __('Two-factor authentication') }}</h2><span class="state {{ $user->hasEnabledTwoFactorAuthentication()?'resolved':'ignored' }}">{{ $user->hasEnabledTwoFactorAuthentication()?__('Enabled'):__('Disabled') }}</span></div>
@if(!$user->two_factor_secret)
<p>{{ __('Use an authenticator app to protect password and SSO sign-ins.') }}</p>
<form action="{{ route('two-factor.enable') }}" method="post">@csrf<button class="btn primary">{{ __('Set up 2FA') }}</button></form>
@else
@if(!$user->hasEnabledTwoFactorAuthentication())
<p>{{ __('Scan this QR code, then enter the six-digit code.') }}</p>
<div class="p-3 w-fit bg-white">{!! $user->twoFactorQrCodeSvg() !!}</div>
<form action="{{ route('two-factor.confirm') }}" method="post" class="flex gap-2">@csrf
<input aria-label="{{ __('Authenticator code') }}" class="ctrl" name="code" required inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}">
<button class="btn primary">{{ __('Confirm') }}</button></form>
@else
<details @if(session('status')) open @endif><summary>{{ __('Recovery codes') }}</summary>
<p>{{ __('Store these one-time codes offline. Regenerating invalidates previous codes.') }}</p>
<pre>{{ implode("\n",$user->recoveryCodes()) }}</pre>
<form action="{{ route('two-factor.regenerate-recovery-codes') }}" method="post">@csrf<button class="btn">{{ __('Regenerate codes') }}</button></form>
</details>
@endif
<form action="{{ route('two-factor.disable') }}" method="post">@csrf @method('DELETE')
<button class="btn text-rose-600">{{ __('Disable 2FA') }}</button></form>
@endif
</section>
<section class="card space-y-4"><h2>{{ __('Linked accounts') }}</h2>
@forelse($providers->filter(fn($p)=>$p->enabled||$linked->contains($p->id)) as $p)
<div class="line"><b>{{ $p->driver==='github'?'GitHub':'OpenID Connect' }}</b>
<form method="post" action="/identity/{{ $p->driver }}">@csrf
@if($linked->contains($p->id)) @method('DELETE') <button class="btn">{{ __('Unlink') }}</button>
@else <button class="btn">{{ __('Link account') }}</button>@endif
</form></div>
@empty <p class="muted">{{ __('No provider enabled.') }}</p>@endforelse
</section>
@if($user->admin)
<h2>{{ __('Instance administration') }} / SSO</h2>
<p class="muted">{{ __('Changing the issuer or client ID removes existing links. Disabling preserves them.') }}</p>
@foreach(['github'=>'GitHub','oidc'=>'OpenID Connect'] as $driver=>$title)
@php($p=$providers->get($driver))
<section class="card space-y-4">
<div class="line"><h2>{{ $title }}</h2>
<span class="state {{ $p?->enabled?'resolved':'ignored' }}">{{ $p?->enabled?__('Enabled'):__('Disabled') }}</span></div>
<div>{{ __('Callback URL') }}<pre>{{ rtrim(config('app.url'),'/') }}/sso/{{ $driver }}/callback</pre></div>
<form method="post" action="/security/{{ $driver }}" class="space-y-4">@csrf
@if($driver==='oidc')
<label>{{ __('Issuer URL') }}<input class="ctrl" type="url" required name="issuer" placeholder="https://id.example.org/realms/team" value="{{ $p?->issuer }}"></label>
@endif
<label>Client ID<input class="ctrl" name="client" required value="{{ $p?->client }}"></label>
<label>Client secret<input class="ctrl" type="password" name="password" required autocomplete="new-password"></label>
<div class="flex gap-2"><button class="btn primary">{{ __('Save and enable') }}</button>
@if($p?->enabled)<button class="btn" name="action" value="disable" formnovalidate>{{ __('Disable') }}</button>@endif</div>
</form></section>
@endforeach
@endif
</x-preferences>
