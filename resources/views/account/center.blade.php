<div class="space-y-4" data-panel>
@include('account.mcp',['global'=>true])
<form data-panel-form method="post" action="/admin/security" class="card space-y-5">
@csrf
<div class="line"><h2><flux:icon.shield-check class="cue purple"/>{{ __('Access policy') }}</h2>
<span class="state {{ config('session.encrypt')?'resolved':'ignored' }}">{{ __('Session encryption') }} · {{ config('session.encrypt')?__('Enabled'):__('Disabled') }}</span></div>
<div class="flex items-center gap-3">
<input type="checkbox" id="admin_mfa" name="admin_mfa" value="1" @checked($policy->admin_mfa)>
<label for="admin_mfa">{{ __('Require two-factor authentication for instance administrators') }}</label>
</div>
<p class="muted">{{ __('Administrators without 2FA will need to enroll before continuing.') }}</p>
<div class="grid sm:grid-cols-2 gap-4">
<label>{{ __('Minimum password length') }}
<input class="ctrl" name="password_min" type="number" min="12" max="64" required value="{{ $policy->password_min }}"></label>
<label>{{ __('Idle timeout in minutes') }}
<input class="ctrl" name="idle_minutes" type="number" min="5" max="{{ config('session.lifetime') }}" required value="{{ min(config('session.lifetime'), $policy->idle_minutes) }}"></label>
</div>
<label>{{ __('Lifetime of new stream keys in days') }}
<input class="ctrl" name="key_days" type="number" min="0" max="3650" required value="{{ $policy->key_days }}"></label>
<p class="muted">{{ __('Zero disables expiry. Rotate existing keys to apply the new lifetime.') }}</p>
<label>{{ __('Additional fields to mask, separated by commas') }}
<input class="ctrl" name="mask_fields" maxlength="500" placeholder="email, phone, customer_id" value="{{ $policy->mask_fields }}"></label>
<p class="muted">{{ __('Applies to new structured logs in all applications. Built-in secret masking stays enabled.') }}</p>
<button class="btn primary">{{ __('Save') }}</button>
</form>
<section class="card space-y-3">
<h2><flux:icon.computer-desktop class="cue blue"/>{{ __('Other active sessions') }}</h2>
@if(config('session.driver')!=='database')
<p>{{ __('Session management requires database sessions.') }}</p>
@else
@forelse($sessions as $device)
<div class="line person flex-wrap"><div class="break-all">{{ $users[$device->user_id]??'—' }}
<p class="muted">{{ $device->ip_address }} · {{ gmdate('Y-m-d H:i:s', $device->last_activity) }} UTC</p></div>
<form data-panel-form method="post" action="/admin/security/sessions/{{ hash('sha256',$device->id) }}">@csrf @method('DELETE')
<x-confirm :message="__('End this session?')">{{ __('Revoke') }}</x-confirm>
</form></div>
@empty <p class="muted">{{ __('No other active sessions.') }}</p>@endforelse
@endif
</section>
<section class="card space-y-3">
<div class="line flex-wrap"><h2><flux:icon.clock class="cue blue"/>{{ __('Login and audit history') }}</h2><small class="muted">{{ __('Latest 100 events · 90 days') }}</small></div>
@forelse($events as $entry)
<div class="person line flex-wrap">
<div class="break-all"><code>{{ $entry->action }}</code> {{ $entry->target }}
<p class="muted">{{ $users[$entry->actor]??($entry->actor?'#'.$entry->actor:'—') }} · {{ $entry->ip }}</p></div>
<time class="muted">{{ $entry->created_at }} UTC</time>
</div>
@empty <p class="muted">{{ __('No activity yet.') }}</p>@endforelse
</section>
</div>
