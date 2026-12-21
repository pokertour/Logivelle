<x-frame>
@auth
<x-shell>
@php($adminPage=request()->is('admin','admin/*'))
<x-slot:title>{{ $adminPage?'Administration':__('My profile') }}</x-slot:title>
<div @class(['preferences', 'admin-page'=>$adminPage])>
@if($adminPage)
<h1><flux:icon.cog-6-tooth class="cue green"/>Administration</h1>
<nav class="subnav">
<x-admin-links/>
</nav>
@elseif(request()->is('profile','security','notifications'))
<h1><flux:icon.user-circle class="cue green"/>{{ __('My profile') }}</h1>
<nav class="subnav">
<x-link href="/profile">{{ __('Account') }}</x-link>
<x-link href="/security">{{ __('Security') }}</x-link>
<x-link href="/notifications">{{ __('Notifications') }}</x-link>
</nav>
@endif
{{ $slot }}
</div></x-shell>
@else
<x-signal-field/>
<header class="line"><x-brand/><x-language/></header>
<main class="preferences">
{{ $slot }}
</main>
@endauth
</x-frame>
