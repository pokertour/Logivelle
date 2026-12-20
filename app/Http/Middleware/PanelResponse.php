<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class PanelResponse
{
    // Preserve native routes, CSRF, policy checks, throttles and non-JS redirects.
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        if ($request->header('X-Logivelle-Panel') !== '1' || ! $request->expectsJson()
            || $request->isMethodSafe()
            || ! $request->is('admin/*', 'notifications', 'notifications/*', 'security/github', 'security/oidc', '*/agents', '*/data/tokens', '*/data/tokens/*')) {
            return $response;
        }

        $session = $request->session();
        if ($response->getStatusCode() === 423 && preg_match('~^([0-9]+)/(agents|data)(?:/tokens(?:/[0-9]+)?)?$~D', $request->path(), $parts)) {
            $session->put('url.intended', '/'.$parts[1].'/'.$parts[2]);
        }
        if (! $response->isRedirect()) {
            return $response;
        }
        if ($errors = $session->pull('errors')) {
            return response()->json(['message' => $errors->first()], 422);
        }
        if ($request->is('admin/security') && $request->boolean('admin_mfa') && ! $request->user()->hasEnabledTwoFactorAuthentication()) {
            return response()->json(['navigate' => '/security']);
        }
        if ($request->is('admin/users/*') && $request->input('action') === 'delete') {
            return response()->json(['navigate' => '/admin']);
        }
        if (! $session->hasAny(['toast', 'saved', 'read_key'])) {
            return $response;
        }
        $session->forget('saved');

        return response()->json(['message' => $session->pull('toast', __('Saved'))]);
    }
}
