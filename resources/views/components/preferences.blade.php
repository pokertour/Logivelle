<x-frame>
@auth
<x-shell>
@php($adminPage=request()->is('admin','admin/*'))
<x-slot:title>{{ $adminPage?'Administration':__('My profile') }}</x-slot:title>
<div class="preferences">
@if($adminPage)
<h1>Administration</h1>
<nav class="subnav">
<x-link href="/admin">{{ __('Users') }}</x-link>
<x-link href="/admin/applications">Applications</x-link>
<x-link href="/admin/agents">Agents</x-link>
<x-link href="/admin/storage">{{ __('Archive storage') }}</x-link>
<x-link href="/admin/sso">SSO</x-link>
<x-link href="/admin/security">{{ __('Security') }}</x-link>
<x-link href="/admin/tickets">Tickets</x-link>
<x-link href="/admin/health">{{ __("Instance health") }}</x-link>
<x-link href="/admin/tools">{{ __("Maintenance") }}</x-link>
</nav>
@elseif(request()->is('profile','security','notifications'))
<h1>{{ __('My profile') }}</h1>
<nav class="subnav">
<x-link href="/profile">{{ __('Account') }}</x-link>
<x-link href="/security">{{ __('Security') }}</x-link>
<x-link href="/notifications">{{ __('Notifications') }}</x-link>
</nav>
@endif
@include('account.messages')
{{ $slot }}
</div></x-shell>
@else
<x-signal-field/>
<header class="line"><x-brand/><x-language/></header>
<main class="preferences">
@include('account.messages')
{{ $slot }}
</main>
@endauth
</x-frame>
