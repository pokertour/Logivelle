<?php

namespace App\Http\Middleware;

use App\Security;
use Closure;
use Illuminate\Http\Request;

class SessionPolicy
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        $policy = Security::policy();
        $session = $request->session();
        if ($session->get('session_version', 0) !== (int) $user->session_version
            || $session->get('last_seen', now()->timestamp) + $policy->idle_minutes * 60 <= now()->timestamp) {
            auth()->logout();
            $session->invalidate();
            $session->regenerateToken();

            return redirect('/login');
        }
        // A visible dashboard automatically refreshes every 30 seconds.
        $refresh = $request->routeIs('*livewire.update') && collect($request->input('components', []))
            ->every(fn ($component) => empty($component['updates']) && empty($component['calls']));
        if (! $refresh || ! $session->has('last_seen')) {
            $session->put('last_seen', now()->timestamp);
        }
        if ($policy->admin_mfa && $user->admin) {
            if ($user->hasEnabledTwoFactorAuthentication()) {
                abort_if($request->routeIs('two-factor.disable'), 403);
            } elseif (! $request->routeIs('security', 'password.confirm', 'password.confirm.store', 'two-factor.enable', 'two-factor.confirm', 'two-factor.disable', 'logout', 'language')) {
                return $request->isMethod('GET') ? redirect('/security') : abort(403);
            }
        }

        $response = $next($request);
        if ($response->isRedirect() && ! $session->has('errors')) {
            if ($request->routeIs('two-factor.confirm', 'two-factor.disable', 'two-factor.regenerate-recovery-codes')) {
                Security::revokeOthers($user->id);
                Security::record($request->route()->getName());
            }
        }

        return $response;
    }
}
