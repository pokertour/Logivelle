<x-frame>
@auth
<x-shell>
<x-slot:title>{{ request()->is('notifications')?__('Notifications'):__('Security') }}</x-slot:title>
<div class="preferences">
@include('account.messages')
{{ $slot }}
</div></x-shell>
@else
<header class="line"><x-brand/><x-language/></header>
<main class="preferences">
@include('account.messages')
{{ $slot }}
</main>
@endauth
</x-frame>
