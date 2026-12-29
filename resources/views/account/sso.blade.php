<div class="space-y-4" data-panel>
<h2><flux:icon.cog-6-tooth class="cue blue"/>{{ __('Instance administration') }} / SSO</h2>
<p class="muted">{{ __('Changing the issuer or client ID removes existing links. Disabling preserves them.') }}</p>
@foreach(['github'=>'GitHub','oidc'=>'OpenID Connect'] as $driver=>$title)
@php($p=$providers->get($driver))
<section class="card space-y-4">
<div class="line"><h2>{{ $title }}</h2>
<span class="state {{ $p?->enabled?'resolved':'ignored' }}">{{ $p?->enabled?__('Enabled'):__('Disabled') }}</span></div>
<div>{{ __('Callback URL') }}<pre>{{ rtrim(config('app.url'),'/') }}/sso/{{ $driver }}/callback</pre></div>
<form data-panel-form method="post" action="/security/{{ $driver }}" class="space-y-4">@csrf
@if($driver==='oidc')
<label>{{ __('Issuer URL') }}<input class="ctrl" type="url" required name="issuer" placeholder="https://id.example.org/realms/team" value="{{ $p?->issuer }}"></label>
<label>{{ __('Additional scopes') }}<input class="ctrl" name="scopes" maxlength="1024" placeholder="profile email groups" value="{{ $p?->scopes }}" aria-describedby="scope-help"></label>
<p id="scope-help" class="muted">{{ __('Separate scopes with spaces. Logivelle always includes openid. Scopes do not grant application roles.') }}</p>
@endif
<label>Client ID<input class="ctrl" name="client" required value="{{ $p?->client }}"></label>
<label>Client secret<input class="ctrl" type="password" name="password" required autocomplete="new-password"></label>
<div class="flex gap-2"><button class="btn primary">{{ __('Save and enable') }}</button>
@if($p?->enabled)<button class="btn" name="action" value="disable" formnovalidate>{{ __('Disable') }}</button>@endif</div>
</form></section>
@endforeach
</div>
