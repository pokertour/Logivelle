<!doctype html>
<html lang="{{ app()->getLocale() }}"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=contain">
<link rel="manifest" href="/manifest.webmanifest">
<link rel="apple-touch-icon" href="/logivelle.png">
<meta name="theme-color" content="#10141a">
<meta name="apple-mobile-web-app-capable" content="yes">
<title>Logivelle · Console</title>
<link rel="icon" href="/logivelle.png">
@vite(['resources/css/app.css','resources/js/app.js'])
<script>if(navigator.standalone) document.documentElement.classList.add("ios-installed");try { localStorage.setItem("flux.appearance",localStorage.getItem("flux.appearance") ?? "dark") } catch {}</script>
@fluxAppearance
</head><body data-panel-error="{{ __('Action failed. Check your access and connection.') }}" data-session-error="{{ __('Please refresh to confirm your session before retrying.') }}">
{{ $slot }}
<x-toast/>
@fluxScripts
</body></html>
