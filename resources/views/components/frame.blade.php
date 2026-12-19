<!doctype html>
<html lang="fr"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Logivelle · Console</title>
@vite('resources/css/app.css')
@fluxAppearance
</head><body>
<header><div class="bar">
<a href="/" class="brand"><svg width="32" height="32" viewBox="0 0 32 32" fill="none"><rect width="32" height="32" rx="10" fill="#6046e8"/><path d="M7 17h5l3-9 4 16 2-7h4" stroke="white" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg>Logivelle</a>
<div class="grow"></div>
@auth <span class="hidden sm:block muted">{{ auth()->user()->email }}</span>
<form action="/logout" method="post">@csrf<button class="btn">Déconnexion</button></form>@endauth
<button class="btn" aria-label="Changer le thème" x-data x-on:click="$flux.dark = !$flux.dark"><flux:icon.moon class="size-4"/></button>
</div></header>
{{ $slot }}
@fluxScripts
</body></html>
