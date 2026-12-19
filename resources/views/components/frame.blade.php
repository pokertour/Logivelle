<!doctype html>
<html lang="{{ app()->getLocale() }}"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Logivelle · Console</title>
<link rel="icon" href="/logivelle.png">
@vite(['resources/css/app.css','resources/js/app.js'])
<script>try { localStorage.setItem("flux.appearance",localStorage.getItem("flux.appearance") ?? "dark") } catch {}</script>
@fluxAppearance
</head><body>
{{ $slot }}
<x-toast/>
@fluxScripts
</body></html>
