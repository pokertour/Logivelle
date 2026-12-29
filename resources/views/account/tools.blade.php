<div class="space-y-4" data-panel>
<section class="card space-y-3">
<div class="line flex-wrap"><h2><flux:icon.arrow-path class="cue green"/>{{ __('Updates') }} · v{{ config('app.version') }}</h2>
<form data-panel-form method="post">@csrf<button class="btn" name="action" value="check">{{ __('Check now') }}</button></form></div>
@if(!empty($updates['tag']))<a href="https://github.com/pokertour/Logivelle/releases/tag/{{ $updates['tag'] }}" target="_blank" rel="noopener noreferrer">{{ $updates['tag'] }} <flux:icon.arrow-up-right class="inline-block size-3.5 shrink-0 align-middle" aria-hidden="true"/></a>@endif
<p class="muted">{{ $updates['checked']??'—' }} UTC · {{ !empty($updates['ok'])?__('Checked'):__('Private repository? Set LOGIVELLE_GITHUB_TOKEN.') }}</p>
</section>
@include('account.geo')
<section class="card space-y-4"><h2><flux:icon.envelope class="cue blue"/>SMTP</h2>
<form data-panel-form method="post" class="space-y-3" x-data="{ scheme: @js($smtp['scheme']??'smtp') }">@csrf
<div class="grid gap-3 sm:grid-cols-2">
@foreach(['host'=>'Host','port'=>'Port','from'=>'Sender email','username'=>'Username','password'=>'Password'] as $name=>$title)
<label>{{ __($title) }}<input class="ctrl w-full" type="{{ ['password'=>'password','port'=>'number','from'=>'email'][$name]??'text' }}" name="{{ $name }}" value="{{ $smtp[$name]??($name==='port'?587:'') }}" autocomplete="off" @required(!in_array($name,['username','password']))></label>
@endforeach
<label>TLS<select class="ctrl w-full" name="scheme" x-model="scheme"><option value="smtp">STARTTLS</option><option value="smtps" @selected(($smtp['scheme']??'')==='smtps')>SMTPS</option><option value="plain" @selected(($smtp['scheme']??'')==='plain')>{{ __('None (unencrypted)') }}</option></select></label>
</div>
<p class="text-rose-500" x-show="scheme==='plain'" x-cloak>{{ __('Without TLS, SMTP sends credentials and messages in clear text. Use it only on a trusted network.') }}</p>
<button name="action" value="smtp" class="btn primary">{{ __('Save') }}</button>
</form>
@if($smtp)
<div class="flex flex-wrap gap-2">
<form data-panel-form method="post">@csrf<button class="btn" name="action" value="test">{{ __('Send test to my address') }}</button></form>
<form data-panel-form method="post">@csrf<input type="hidden" name="action" value="reset"><x-confirm :message="__('Reset SMTP settings?')">{{ __('Reset') }}</x-confirm></form>
</div>@endif
</section>
<section class="card space-y-2"><h2><flux:icon.circle-stack class="cue purple"/>{{ __('Backup and restore') }}</h2>
<x-link class="btn w-fit" href="/admin/portability">{{ __("Data transfer") }} <flux:icon.arrow-up-right class="inline-block size-3.5 shrink-0 align-middle" aria-hidden="true"/></x-link>
@php
$engine=DB::getDriverName();
$guide=\App\RecoveryGuide::commands($engine);
$blocks=DB::table('log_blocks')->where('ready',true);
$failed=(clone $blocks)->where('check_failed',true)->count();
@endphp
<div class="line flex-wrap"><b>{{ __('Archive integrity') }}</b>
<span @class(['state','open'=>$failed,'ignored'=>!$failed])>{{ __('Failed checks') }} · {{ $failed }}</span></div>
<p class="muted">{{ __('Last check') }} · {{ $blocks->max('checked_at') ?? '—' }} UTC</p>
@if($failed)<p role="alert">{{ __('Check storage access and block IDs in the server logs before restoring.') }}</p>@endif
<details class="space-y-3" wire:ignore.self>
<summary>{{ __('Recovery assistant') }} · {{ $engine }} · v{{ config('app.version') }}</summary>
<p>{{ __('Run these commands from the standard Compose folder. Backup stops the application temporarily. Keep APP_KEY, volumes and external archives separately.') }}</p>
<x-snippet :label="__('1. Create a backup')" :code="$guide['backup']"/>
<p class="muted">{{ __('Store the dump and checksum securely off the host. Use a fresh destination and the same release for each restore test.') }}</p>
<x-snippet :label="__('2. Verify and restore a separate copy')" :code="$guide['restore']"/>
<p>{{ __('The active database is unchanged. Check the restored data before switching.') }}</p>
</details>
<a href="https://github.com/pokertour/Logivelle/blob/main/docs/maintenance.md" target="_blank" rel="noopener noreferrer">{{ __('Documentation') }} <flux:icon.arrow-up-right class="inline-block size-3.5 shrink-0 align-middle" aria-hidden="true"/></a>
</section>
</div>
