<x-frame>
<x-signal-field/>
<main class="access">
<x-brand/>
<section class="panel card verification" x-data="{backup:@js($errors->has('recovery_code'))}">
    <div class="verification-head"><x-language/></div>
    <div class="shield"><flux:icon.shield-check class="size-7"/></div>
    <h1>{{ __('Two-factor authentication') }}</h1>
    <p class="muted" x-show="!backup">{{ __('Enter the six-digit code from your authenticator app.') }}</p>
    <p class="muted" x-cloak x-show="backup">{{ __('Enter one of your unused recovery codes.') }}</p>
    <form action="{{ route('two-factor.login.store') }}" method="post">
        @csrf
        <label x-show="!backup">{{ __('Authenticator code') }}
            <input x-ref="otp" class="ctrl otp" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" :disabled="backup" required autofocus>
        </label>
        <label x-cloak x-show="backup">{{ __('Recovery code') }}
            <input x-ref="recovery" class="ctrl text-center font-mono" name="recovery_code" :disabled="!backup" spellcheck="false" autocapitalize="off" autocomplete="off" required>
        </label>
        <button class="btn primary">{{ __('Continue') }}<flux:icon.arrow-right class="size-4"/></button>
        <button type="button" class="btn" @click="backup=!backup; $nextTick(()=> (backup?$refs.recovery:$refs.otp).focus())">
            <span x-show="!backup">{{ __('Use a recovery code') }}</span>
            <span x-cloak x-show="backup">{{ __('Use an authenticator') }}</span>
        </button>
    </form>
</section>
</main>
</x-frame>
