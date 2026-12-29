<x-frame>
@auth
<x-shell>
@php($adminPage=request()->is('admin','admin/*'))
<x-slot:title>{{ $adminPage?__(\App\AdminSections::current(request()->path())):__('My profile') }}</x-slot:title>
<div @class(['preferences', 'admin-page'=>$adminPage])>
@if($adminPage)
<h1><flux:icon.cog-6-tooth class="cue green"/>Administration / {{ __(\App\AdminSections::current(request()->path())) }}</h1>
<div class="admin-sections" x-data="{expanded:false}" :class="{'is-open':expanded}" @keydown.escape="expanded=false;$refs.toggle.focus()" @click.outside="expanded=false">
<button class="btn" x-ref="toggle" aria-controls="admin-sections" :aria-expanded="expanded" @click="expanded=!expanded">
<flux:icon.squares-2x2 class="size-4"/><span x-text="$refs.sections.querySelector('[aria-current]')?.textContent.trim() || $el.textContent">{{ __('Users') }}</span><flux:icon.chevron-down class="size-4"/>
</button>
<nav id="admin-sections" class="subnav" x-ref="sections"><x-admin-links/></nav>
</div>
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
