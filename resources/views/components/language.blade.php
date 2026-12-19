<form action="/language/{{ app()->isLocale('fr')?'en':'fr' }}" method="post">@csrf
<button class="nav" title="{{ app()->isLocale('fr')?'English':'Français' }}"><flux:icon.language class="size-5"/> {{ app()->isLocale('fr')?'English':'Français' }}</button>
</form>
