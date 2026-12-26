<!doctype html>
<html lang="{{ app()->getLocale() }}"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=contain">
<link rel="manifest" href="/manifest.webmanifest">
<link rel="apple-touch-icon" href="/logivelle.png">
<meta name="theme-color" content="#10141a">
<meta name="apple-mobile-web-app-capable" content="yes">
@php
    $section = match (true) {
        request()->is('/') => 'Overview',
        request()->is('login') => 'Sign in',
        request()->is('reports') => 'Reports',
        request()->is('security','two-factor-challenge') => 'Two-factor authentication',
        request()->is('profile') => 'My profile',
        request()->is('notifications') => 'Notifications',
        request()->is('inbox') => 'Inbox',
        request()->is('admin/health') => 'Instance health',
        request()->is('admin/applications') => 'Applications',
        request()->is('admin/agents') => 'Agents',
        request()->is('admin/fleet') => 'Fleet operations',
        request()->is('admin/storage','admin/storage/*') => 'Archive storage',
        request()->is('admin/security') => 'Security',
        request()->is('admin/sso') => 'SSO',
        request()->is('admin/tickets') => 'Tickets',
        request()->is('admin/tools') => 'Maintenance',
        request()->is('admin/portability') => 'Data transfer',
        request()->is('*/privacy') => 'Privacy',
        request()->is('*/settings') => 'Streams and settings',
        request()->is('*/integrations/*') => 'Integrations',
        request()->is('*/routing') => 'Stream routing',
        request()->is('*/pipeline') => 'Parsing & storage',
        request()->is('*/incidents') => 'Incidents',
        request()->is('*/diagnostics') => 'Ingestion diagnostics',
        request()->is('*/pulse') => 'Logivelle Pulse',
        request()->is('*/intelligence') => 'Intelligence',
        request()->is('*/investigation') => 'Security investigation',
        request()->is('*/insights') => 'Log insights',
        request()->is('*/agents') => 'Agents',
        request()->is('*/data') => 'Exports and API',
        request()->is('*/ops/tail') => 'Live',
        request()->is('*/ops/monitors') => 'Monitors & rules',
        request()->is('*/ops/releases') => 'Deployments',
        request()->is('*/ops/volume') => 'Storage volume',
        request()->is('admin','admin/*') => 'Administration',
        default => 'Console',
    };
@endphp
<title>{{ __($section) }} · Logivelle</title>
<link rel="icon" href="/logivelle.png">
@vite(['resources/css/app.css','resources/js/app.js'])
<script>if(navigator.standalone) document.documentElement.classList.add("ios-installed");try { localStorage.setItem("flux.appearance",localStorage.getItem("flux.appearance") ?? "dark") } catch {}</script>
@fluxAppearance
</head><body data-copied="{{ __('Copied') }}" data-copy-error="{{ __('Select and copy the code manually.') }}" data-panel-error="{{ __('Action failed. Check your access and connection.') }}" data-session-error="{{ __('Please refresh to confirm your session before retrying.') }}">
{{ $slot }}
<x-toast/>
@fluxScripts
</body></html>
