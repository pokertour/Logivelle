<?php

namespace App\Http\Controllers;

use App\Security;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;

class McpClients
{
    public function create(Request $request, ClientRepository $clients)
    {
        abort_unless(auth()->user()->admin, 403);
        $data = $request->validate(['name' => 'required|string|max:80', 'redirect' => 'required|string|max:1024|url:https,http']);
        $uri = parse_url($data['redirect']);
        abort_if(isset($uri['user']) || isset($uri['fragment']) || str_contains($data['redirect'], '*') ||
            ($uri['scheme'] !== 'https' && ! in_array($uri['host'], ['localhost', '127.0.0.1', '[::1]'], true)), 422);
        $client = $clients->createAuthorizationCodeGrantClient($data['name'], [$data['redirect']], false);
        Security::record('mcp.client.created', $client->id);

        return back()->with('toast', __('Saved'));
    }

    // Dynamic clients may discover an approved public ID, never create new redirect targets.
    public function registration(Request $request)
    {
        $uris = $request->input('redirect_uris');
        if (is_array($uris) && count($uris) === 1 && array_is_list($uris)) {
            foreach (Client::where('revoked', false)->whereNull('secret')->get() as $client) {
                if ($client->redirect_uris === $uris && in_array('authorization_code', $client->grant_types, true)) {
                    return response()->json(['client_id' => $client->id, 'client_name' => $client->name, 'redirect_uris' => $uris,
                        'token_endpoint_auth_method' => 'none', 'grant_types' => ['authorization_code', 'refresh_token'], 'response_types' => ['code'], 'scope' => 'mcp:use'], 201);
                }
            }
        }

        return response()->json(['error' => 'invalid_redirect_uri', 'error_description' => 'An instance administrator must first register the exact redirect URI.'], 400);
    }

    public function revoke(string $client, Request $request)
    {
        $global = $request->routeIs('mcp.disable');
        abort_if($global && ! auth()->user()->admin, 403);
        DB::transaction(function () use ($client, $global) {
            if ($global) {
                Client::findOrFail($client)->forceFill(['revoked' => true])->save();
            }
            $tokens = DB::table('oauth_access_tokens')->where('client_id', $client)
                ->when(! $global, fn ($q) => $q->where('user_id', auth()->id()));
            DB::table('oauth_refresh_tokens')->whereIn('access_token_id', (clone $tokens)->select('id'))->update(['revoked' => true]);
            $tokens->update(['revoked' => true]);
            DB::table('oauth_auth_codes')->where('client_id', $client)->when(! $global, fn ($q) => $q->where('user_id', auth()->id()))->update(['revoked' => true]);
        });
        Security::record($global ? 'mcp.disabled' : 'mcp.revoked', $client);

        return back()->with('toast',__('Saved'));
    }
}
