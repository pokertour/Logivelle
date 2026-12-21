<?php

namespace App\Http\Middleware;

use App\Security;
use Closure;
use Illuminate\Http\Request;

class McpAccess
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->bearerToken() || ! ($user = $request->user('mcp'))) {
            return response()->json(['error' => 'invalid_token'], 401);
        }
        if (! $user->tokenCan('mcp:use') || ($user->admin && Security::policy()->admin_mfa && ! $user->hasEnabledTwoFactorAuthentication())) {
            return response()->json(['error' => 'insufficient_scope'], 403);
        }
        auth()->shouldUse('mcp');

        return $next($request);
    }
}
