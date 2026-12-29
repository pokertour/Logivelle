<section class="card space-y-4">
<h2><flux:icon.link class="cue purple"/>MCP · OAuth</h2>
<x-snippet label="MCP" :code="rtrim(config('app.url'),'/').'/mcp'"/>
@if($global)
<p class="muted">{{ __('Register the exact OAuth callback URL supplied by your AI client. Only trusted HTTPS or loopback destinations are allowed.') }}</p>
<form data-panel-form method="post" action="/admin/security/mcp" class="flex flex-wrap gap-2">@csrf
<input required class="ctrl" name="name" maxlength="80" aria-label="{{ __('Client name') }}" placeholder="{{ __('Client name') }}">
<input required type="url" class="ctrl grow" name="redirect" aria-label="{{ __('Callback URL') }}" placeholder="https://…/oauth/callback">
<button class="btn primary">{{ __('Add') }}</button>
</form>
@else
<p class="muted">{{ __('Connect your AI client with OAuth. Read-only access follows your application permissions.') }}</p>
@endif
@foreach(\Laravel\Passport\Client::where('revoked',false)->when(!$global,fn($q)=>$q->whereIn('id',DB::table('oauth_access_tokens')->where('user_id',auth()->id())->select('client_id')->where(function($q){ $q->where('revoked',false)->orWhereIn('id',DB::table('oauth_refresh_tokens')->where('revoked',false)->select('access_token_id')); })))->get() as $client)
<div class="line person flex-wrap"><div class="break-all"><b>{{ $client->name }}</b><p>{{ $client->redirect_uris[0]??'' }}</p><code>{{ $client->id }}</code></div>
<form method="post" action="{{ $global?'/admin/security':'/profile' }}/mcp/{{ $client->id }}">@csrf
<x-confirm :message="$global?__('Revoke this client for everyone?'):__('Revoke access for this client?')">{{ __('Revoke') }}</x-confirm>
</form></div>
@endforeach
</section>
