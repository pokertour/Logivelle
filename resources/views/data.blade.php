<div data-panel class="preferences space-y-5">
<h1><flux:icon.arrow-down-tray class="cue green"/>{{ $app->name }} / {{ __('Exports and API') }}</h1>
<section class="card space-y-4">
<h2><flux:icon.arrow-down-tray class="cue blue"/>{{ __('Export logs') }}</h2>
<form method="get" action="/{{ $app->id }}/data/export/json" class="flex flex-wrap gap-3">
<select name="stream" class="ctrl max-w-full" aria-label="{{ __('Streams') }}"><option value="">{{ __('All streams') }}</option>
@foreach($streams as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
<select name="level" class="ctrl" aria-label="{{ __('Level') }}"><option value="">{{ __('All levels') }}</option>
@foreach(\App\Operations::LEVELS as $level)<option>{{ $level }}</option>@endforeach</select>
@foreach(['csv','json','ndjson'] as $format)<button class="btn" formaction="/{{ $app->id }}/data/export/{{ $format }}">{{ strtoupper($format) }} ↓</button>@endforeach
</form></section>
<section class="card space-y-4">
<h2><flux:icon.code-bracket class="cue blue"/>{{ __('Read-only API') }} · {{ $tokens->count() }}</h2>
<p class="muted">{{ __('One permission per token. Expires in 30 days.') }}</p>
<form data-panel-form method="post" class="flex flex-wrap gap-3" action="/{{ $app->id }}/data/tokens">@csrf
<select name="scope" class="ctrl max-w-full" aria-label="{{ __('Permission') }}">
<option value="metadata">{{ __('Event metadata') }}</option>
<option value="incidents">{{ __('Incidents') }}</option>
<option value="events">{{ __('Events with payloads') }}</option></select>
<button class="btn primary">{{ __('Create token') }}</button></form>
@if(session('read_key'))<x-snippet :label="__('Copy this key now. It will not be shown again.')" :code="decrypt(session('read_key'))"/>@endif
@foreach($tokens as $token)
<div class="line flex-wrap gap-2"><div><b>GET /api/v1/read/{{ $token->scope }}</b><p class="muted">#{{ $token->id }} · {{ __('Expires') }} {{ $token->expires_at }} UTC</p></div>
<form data-panel-form method="post" action="/{{ $app->id }}/data/tokens/{{ $token->id }}">@csrf @method('DELETE')<x-confirm :message="__('Revoke key?')">{{ __('Revoke') }}</x-confirm></form></div>
@endforeach
</section>
<a class="btn w-fit" href="https://github.com/pokertour/Logivelle-Agent" target="_blank" rel="noopener noreferrer">Logivelle Agent <flux:icon.arrow-up-right class="inline-block size-3.5 shrink-0 align-middle" aria-hidden="true"/></a>
</div>
