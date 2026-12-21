<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

final class OAuthResource
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->is('oauth/authorize', 'oauth/token')) {
            if ($request->has('resource') && $request->input('resource') !== rtrim(config('app.url'), '/').'/mcp') {
                return response()->json(['error' => 'invalid_target'], 400);
            }
            if ($request->isMethod('GET') && $request->is('oauth/authorize') &&
                ($request->input('code_challenge_method') !== 'S256' || ! $request->filled('code_challenge'))) {
                return response()->json(['error' => 'invalid_request', 'error_description' => 'S256 PKCE required'], 400);
            }
        }

        return $next($request);
    }
}
