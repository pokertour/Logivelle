<x-frame>
<x-signal-field/>
<main class="access">
<x-brand/>
<div class="panel card space-y-5">
<div class="line"><h1>{{ __('Sign in') }}</h1><x-language/></div>
@if($errors->has('sso'))<p class="text-red-500">{{ $errors->first('sso') }}</p>@endif
<form action="/login" method="post" class="space-y-5">
@csrf
<flux:input name="email" type="email" :label="__('Email address')" autocomplete="username" required autofocus/>
<flux:input name="password" type="password" :label="__('Password')" autocomplete="current-password" required viewable/>
<button class="btn primary w-full">{{ __('Sign in') }} <flux:icon.arrow-right class="size-4"/></button>
</form>
@foreach($providers as $driver)
<form method="post" action="/sso/{{ $driver }}">@csrf<button class="btn w-full">{{ __('Continue with') }} {{ $driver==='github'?'GitHub':'OpenID Connect' }}</button></form>
@endforeach
</div>
</main></x-frame>
