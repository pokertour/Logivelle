<section class="card space-y-4" data-push>
    <div class="line flex-wrap gap-2">
        <h2><flux:icon.bell-alert class="cue gold"/>{{ __('Push notifications') }}</h2>
        <button type="button" class="btn" hidden data-install>{{ __('Install Logivelle') }}</button>
    </div>
    <p class="muted" data-install-help>{{ __('Use the browser menu to install Logivelle. On iPhone or iPad, use Share → Add to Home Screen, then open the installed app.') }}</p>
    <p class="muted" data-push-status role="status" data-blocked="{{ __('Notifications blocked. Allow them in browser settings.') }}" data-unavailable="{{ __('Push requires HTTPS and a compatible browser or installed app.') }}"></p>
    @if($projects->isNotEmpty())
    <form method="post" action="/notifications/push" class="space-y-3" data-push-form data-saved="{{ __('Saved') }}" data-key="{{ \App\BrowserPush::keys()['publicKey'] }}" data-error="{{ __('Unable to enable push. Check the browser permission and connection.') }}" data-limit="{{ __('Remove a device first. Each application supports ten devices per user.') }}">
        @csrf
        <div class="grid gap-3 sm:grid-cols-2">
            <label>Application<select class="ctrl" name="project_id">@foreach($projects as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></label>
            <label>{{ __('Device name') }}<input class="ctrl" name="device" maxlength="48" value="{{ __('This device') }}" required></label>
        </div>
        <label>{{ __('Severity') }}<select class="ctrl" name="critical"><option value="0">{{ __('Error and above') }}</option><option value="1">{{ __('Critical and above') }}</option></select></label>
        <label class="check"><input id="push-monitor" type="checkbox" name="monitor_alerts">  {{ __('Include monitor alerts and recoveries') }}</label>
        <p class="muted">{{ __('Only the alert type appears on screen. Enable once per application on a personal device. Push remains active after sign-out.') }}</p>
        <button type="submit" class="btn primary" disabled>{{ __('Enable or update push') }}</button>
    </form>
    @endif
</section>
