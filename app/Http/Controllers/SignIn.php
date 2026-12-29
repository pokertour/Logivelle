<?php

namespace App\Http\Controllers;

use App\Models\User;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SignIn
{
    public function configure(Request $request, string $driver)
    {
        abort_unless($request->user()->admin, 403);
        abort_unless(in_array($driver, ['oidc', 'github']), 404);
        $current = DB::table('providers')->where('driver', $driver)->first();
        if ($request->input('action') === 'disable') {
            DB::table('providers')->where('driver', $driver)->update(['enabled' => false]);

            \App\Security::record('sso.disabled', $driver);
        return back()->with('saved', true);
        }
        $request->validate(['client' => 'required|string|max:255', 'password' => 'required|string|max:2048', 'issuer' => ($driver === 'oidc' ? 'required' : 'nullable').'|url:https|max:255']);
        $issuer = $driver === 'github' ? 'https://github.com' : rtrim($request->issuer, '/');
        if ($driver === 'oidc' && ! preg_match('~^https://[a-z0-9.-]+(?:/[a-zA-Z0-9._/-]+)?$~D', $issuer)) {
            return back()->withErrors(['issuer' => __('Invalid issuer')]);
        }
        $scopes = null;
        if ($driver === 'oidc') {
            $request->validate(['scopes' => ['nullable', 'string', 'max:1024', 'regex:/\A[\x20-\x21\x23-\x5B\x5D-\x7E]*\z/']]);
            $tokens = explode(' ', $request->input('scopes', $current?->scopes) ?? '');
            $scopes = implode(' ', array_unique(array_diff($tokens, ['', 'openid'])));
        }
        DB::transaction(function () use ($current, $request, $issuer, $driver, $scopes) {
            if ($current && ($issuer !== $current->issuer || $request->client !== $current->client)) {
                DB::table('providers')->where('id', $current->id)->delete();
            }
            DB::table('providers')->updateOrInsert(compact('driver'), ['scopes' => $scopes, 'issuer' => $issuer, 'client' => $request->client, 'secret' => encrypt($request->password), 'enabled' => true]);
        });

        \App\Security::record('sso.configured', $driver);
        return back()->with('saved', true);
    }

    public function unlink(string $driver)
    {
        DB::table('identities')->where('user_id', auth()->id())->whereIn('provider_id', DB::table('providers')->select('id')->where('driver', $driver))->delete();

        \App\Security::record('identity.unlinked', $driver);
        return back()->with('saved', true);
    }

    private function provider($driver)
    {
        return DB::table('providers')->where(['driver' => $driver, 'enabled' => true])->first() ?? abort(404);
    }

    private function client()
    {
        return Http::acceptJson()->withoutRedirecting()->timeout(6)->connectTimeout(3);
    }

    // Pin metadata requests to a public address. Never follow provider redirects on the server.
    private function oidcClient(string $url)
    {
        $host = parse_url($url, PHP_URL_HOST);
        $ip = gethostbyname($host);
        if (! extension_loaded('curl') || ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)) {
            throw new \RuntimeException;
        }

        return $this->client()->withOptions(['curl' => [CURLOPT_RESOLVE => ["$host:443:$ip"]]]);
    }

    private function endpoints($p)
    {
        if ($p->driver === 'github') {
            return ['authorization_endpoint' => 'https://github.com/login/oauth/authorize', 'token_endpoint' => 'https://github.com/login/oauth/access_token'];
        }
        $d = $this->oidcClient($p->issuer)->get($p->issuer.'/.well-known/openid-configuration')->throw()->json();
        if (($d['issuer'] ?? null) !== $p->issuer) {
            throw new \RuntimeException;
        }
        $origin = 'https://'.parse_url($p->issuer, PHP_URL_HOST).'/';
        foreach (['authorization_endpoint', 'token_endpoint', 'jwks_uri'] as $field) {
            if (! str_starts_with($d[$field] ?? '', $origin)) {
                throw new \RuntimeException;
            }
        }

        return $d;
    }

    private function failure()
    {
        return redirect(auth()->check() ? '/security' : '/login')->withErrors(['sso' => __('Sign-in failed. Check your provider and account link.')]);
    }

    public function start(Request $request, string $driver)
    {
        $p = $this->provider($driver);
        try {
            $d = $this->endpoints($p);
        } catch (\Throwable) {
            return $this->failure();
        }
        $state = Str::random(48);
        $nonce = Str::random(48);
        $verifier = Str::random(64);
        $redirect = rtrim(config('app.url'), '/')."/sso/$driver/callback";
        $request->session()->put('sso', compact('state', 'nonce', 'verifier', 'redirect') + ['provider' => $p->id, 'user' => auth()->id(), 'time' => time()]);
        $params = ['client_id' => $p->client, 'redirect_uri' => $redirect, 'response_type' => 'code', 'state' => $state, 'scope' => $driver === 'github' ? 'read:user' : trim('openid '.($p->scopes ?? '')), 'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256'];
        if ($driver === 'oidc') {
            $params['nonce'] = $nonce;
        }

        return redirect()->away($d['authorization_endpoint'].'?'.http_build_query($params));
    }

    private function subject($p, $s, string $code): string
    {
        $d = $this->endpoints($p);
        $args = ['code' => $code, 'redirect_uri' => $s['redirect'], 'grant_type' => 'authorization_code', 'code_verifier' => $s['verifier']];
        $http = $p->driver === 'github' ? $this->client() : $this->oidcClient($p->issuer);
        if ($p->driver === 'github' || ! in_array('client_secret_basic', $d['token_endpoint_auth_methods_supported'] ?? ['client_secret_basic'])) {
            $args += ['client_id' => $p->client, 'client_secret' => decrypt($p->secret)];
        } else {
            $http->withBasicAuth($p->client, decrypt($p->secret));
        }
        $token = $http->asForm()->post($d['token_endpoint'], $args)->throw()->json();
        if ($p->driver === 'github') {
            $id = $this->client()->withToken($token['access_token'])->get('https://api.github.com/user')->throw()->json('id');
            if (! is_int($id) || $id < 1) {
                throw new \RuntimeException;
            }

            return (string) $id;
        }
        $keys = $this->oidcClient($p->issuer)->get($d['jwks_uri'])->throw()->json('keys');
        $rsa = array_values(array_filter($keys, fn ($k) => $k['kty'] === 'RSA' && ($k['use'] ?? 'sig') === 'sig' && ($k['alg'] ?? 'RS256') === 'RS256'));
        $claims = JWT::decode($token['id_token'], JWK::parseKeySet(['keys' => $rsa], 'RS256'));
        $aud = (array) ($claims->aud ?? []);
        if (($claims->iss ?? null) !== $p->issuer || ! in_array($p->client, $aud, true) ||
        ((count($aud) > 1 || isset($claims->azp)) && ($claims->azp ?? null) !== $p->client) ||
        ! hash_equals($s['nonce'], $claims->nonce ?? '') || ! is_int($claims->iat ?? null) || ! is_int($claims->exp ?? null) || $claims->iat > time() + 30 ||
        ! is_string($claims->sub ?? null) || $claims->sub === '') {
            throw new \RuntimeException;
        }

        return $claims->sub;
    }

    public function callback(Request $request, string $driver)
    {
        $s = $request->session()->pull('sso');
        $p = $this->provider($driver);
        abort_unless($s && $s['provider'] === $p->id && $s['user'] === auth()->id() && time() - $s['time'] < 600 && is_string($request->state) && hash_equals($s['state'], $request->state), 403);
        if (! $request->filled('code')) {
            return $this->failure();
        }
        try {
            $subject = hash('sha256', $this->subject($p, $s, $request->code));
        } catch (\Throwable) {
            return $this->failure();
        }
        $pair = ['provider_id' => $p->id, 'subject' => $subject];
        if ($s['user']) {
            if (! DB::table('identities')->insertOrIgnore($pair + ['user_id' => $s['user']])) {
                return $this->failure();
            }

            \App\Security::record('identity.linked', $driver);
            return redirect('/security')->with('saved', true);
        }
        $user = User::find(DB::table('identities')->where($pair)->value('user_id'));
        if (! $user) {
            return $this->failure();
        }
        $request->session()->regenerate();
        $request->session()->forget(['login.id', 'login.remember', 'local_challenge', 'auth.password_confirmed_at']);
        if ($user->hasEnabledTwoFactorAuthentication()) {
            session(['login.id' => $user->id, 'login.remember' => false]);

            return redirect()->route('two-factor.login');
        }
        Auth::login($user);

        return redirect('/');
    }
}
