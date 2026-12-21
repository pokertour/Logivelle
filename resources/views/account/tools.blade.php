<div class="space-y-4" data-panel>
<section class="card space-y-3">
<div class="line flex-wrap"><h2><flux:icon.arrow-path class="cue green"/>{{ __('Updates') }} · v{{ config('app.version') }}</h2>
<form data-panel-form method="post">@csrf<button class="btn" name="action" value="check">{{ __('Check now') }}</button></form></div>
@if(!empty($updates['tag']))<a href="https://github.com/pokertour/Logivelle/releases/tag/{{ $updates['tag'] }}" target="_blank" rel="noopener noreferrer">{{ $updates['tag'] }} ↗</a>@endif
<p class="muted">{{ $updates['checked']??'—' }} UTC · {{ !empty($updates['ok'])?__('Checked'):__('Private repository? Set LOGIVELLE_GITHUB_TOKEN.') }}</p>
</section>
<section class="card space-y-4"><h2><flux:icon.envelope class="cue blue"/>SMTP</h2>
<form data-panel-form method="post" class="space-y-3">@csrf
<div class="grid gap-3 sm:grid-cols-2">
@foreach(['host'=>'Host','port'=>'Port','from'=>'Sender email','username'=>'Username','password'=>'Password'] as $name=>$title)
<label>{{ __($title) }}<input class="ctrl w-full" type="{{ ['password'=>'password','port'=>'number','from'=>'email'][$name]??'text' }}" name="{{ $name }}" value="{{ $smtp[$name]??($name==='port'?587:'') }}" autocomplete="off" @required(!in_array($name,['username','password']))></label>
@endforeach
<label>TLS<select class="ctrl w-full" name="scheme"><option value="smtp">STARTTLS</option><option value="smtps" @selected(($smtp['scheme']??'')==='smtps')>SMTPS</option></select></label>
</div>
<button name="action" value="smtp" class="btn primary">{{ __('Save') }}</button>
</form>
@if($smtp)
<div class="flex flex-wrap gap-2">
<form data-panel-form method="post">@csrf<button class="btn" name="action" value="test">{{ __('Send test to my address') }}</button></form>
<form data-panel-form method="post">@csrf<input type="hidden" name="action" value="reset"><x-confirm :message="__('Reset SMTP settings?')">{{ __('Reset') }}</x-confirm></form>
</div>@endif
</section>
<section class="card space-y-3">
<h2><flux:icon.key class="cue purple"/>{{ __('License') }} · {{ $license['plan']??'Community' }}</h2>
@if($license)<p>{{ __('Expires') }} · {{ gmdate('Y-m-d H:i',$license['expires']) }} UTC</p>@endif
<p>{{ __('Read tokens per user and application') }} · Community 3 / Pro 20 / Enterprise 100</p>
<form data-panel-form method="post" class="flex gap-2 flex-wrap">@csrf
<input type="password" class="ctrl grow min-w-0" name="token" autocomplete="off" required placeholder="{{ __('Signed license') }}">
<button name="action" value="license" class="btn">{{ __('Activate') }}</button></form>
@if($license)<form data-panel-form method="post">@csrf<input type="hidden" name="action" value="license"><x-confirm message="Community ?">{{ __('Reset') }}</x-confirm></form>@endif
</section>
<section class="card space-y-2"><h2><flux:icon.circle-stack class="cue purple"/>{{ __('Backup and restore') }}</h2>
<p>{{ __('Stop ingestion and the scheduler before taking a snapshot. Keep APP_KEY separately.') }}</p>
<x-snippet label="SQLite" code="php artisan logivelle:backup /data/backup.sqlite&#10;php artisan logivelle:restore /data/backup.sqlite /data/restored.sqlite"/>
<a href="https://github.com/pokertour/Logivelle/blob/main/docs/maintenance.md" target="_blank" rel="noopener noreferrer">{{ __('Documentation') }} ↗</a>
</section>
</div>
