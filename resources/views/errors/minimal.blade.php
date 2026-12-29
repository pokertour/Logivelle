{{-- Self-contained: error pages must render without the database, a session or built assets. --}}
@php
    $code = trim($__env->yieldContent('code'));
    $lang = request()->route() ? app()->getLocale() : (request()->getPreferredLanguage(['en', 'fr']) ?? 'en');
    $title = [
        '401' => 'Sign in to continue',
        '403' => 'You do not have access to this page',
        '404' => 'Page not found',
        '419' => 'Your session has expired',
        '429' => 'Too many requests',
        '500' => 'Something went wrong on the server',
        '503' => 'Service temporarily unavailable',
    ][$code] ?? null;
    $hint = [
        '403' => 'Ask an administrator to check your role.',
        '404' => 'The address may be wrong or the item was deleted.',
        '419' => 'Reload the page, then try again.',
        '429' => 'Wait a moment, then try again.',
        '500' => 'Try again. If the problem continues, check the server logs.',
        '503' => 'Try again in a few minutes.',
    ][$code] ?? null;
@endphp
<!doctype html>
<html lang="{{ $lang }}"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $code }} · Logivelle</title>
<link rel="icon" href="/logivelle.png">
<script>try{const mode=localStorage.getItem('flux.appearance')??'dark';document.documentElement.classList.toggle('light',mode==='light'||(mode==='system'&&matchMedia('(prefers-color-scheme: light)').matches))}catch{}</script>
<style>
:root{color-scheme:dark;--bg:#0d1014;--paper:#13171c;--ink:#e0e6ee;--muted:#99a5b2;--line:#2a3139;--accent:#62e1b5}
.light{color-scheme:light;--bg:#f4f6f7;--paper:#fff;--ink:#1b222a;--muted:#54606e;--line:#d5dbe2;--accent:#006953}
*{box-sizing:border-box}
body{margin:0;min-height:100svh;display:grid;place-items:center;padding:16px;background:var(--bg);color:var(--ink);font:14px/1.6 "Inter Variable",system-ui,sans-serif}
main{width:min(420px,100%);padding:32px 26px;text-align:center;background:var(--paper);border:1px solid var(--line);border-top:2px solid var(--accent);border-radius:9px}
code{display:block;margin-top:14px;color:var(--accent);font:13px "IBM Plex Mono",monospace}
h1{margin:4px 0 8px;font-size:20px;font-weight:600;letter-spacing:-.4px}
p{margin:0;color:var(--muted)}
a{display:inline-block;margin-top:22px;padding:9px 16px;border-radius:5px;background:var(--accent);color:var(--paper);font-weight:600;text-decoration:none}
a:focus-visible{outline:2px solid var(--ink);outline-offset:2px}
</style>
</head><body>
<main>
<img src="/logivelle.png" alt="" width="44" height="44">
<code>{{ $code }}</code>
<h1>@if($title){{ __($title, [], $lang) }}@else @yield('message') @endif</h1>
@if($hint)<p>{{ __($hint, [], $lang) }}</p>@endif
<x-link href="/">{{ __('Back to Logivelle', [], $lang) }}</x-link>
</main>
</body></html>
