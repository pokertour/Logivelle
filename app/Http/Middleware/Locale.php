<?php

namespace App\Http\Middleware;

class Locale
{
    public function handle($request, \Closure $next)
    {
        $locale = $request->user()?->locale ?? session('locale', 'fr');
        app()->setLocale(in_array($locale, ['en', 'fr']) ? $locale : 'fr');

        return $next($request);
    }
}
