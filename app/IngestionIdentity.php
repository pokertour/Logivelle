<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\IpUtils;

final class IngestionIdentity
{
    public static function deny(string $reason, string $target, int $status = 401, ?int $project = null): never
    {
        RateLimiter::attempt('ingest-denied:'.$target.':'.$reason, 1, function () use ($reason, $target, $project) {
            Security::record('ingestion.'.$reason, $target);
            if ($project) {
                $users = DB::table('users')->where('suspended', false)->where(fn ($q) => $q->where('admin', true)->orWhereIn('id', DB::table('members')->where('project_id', $project)->where('role', 'admin')->select('user_id')));
                DB::table('notices')->insertUsing(['user_id', 'project_id', 'kind', 'created_at'], $users->selectRaw('id, ?, ?, ?', [$project, 'Ingestion authentication alert', now()]));
            }

            return true;
        }, 300);
        abort($status);
    }

    private static function verify(Request $request, string $key, string $target, ?int $project = null): void
    {
        $ts = $request->header('X-Logivelle-Time', '');
        $nonce = $request->header('X-Logivelle-Nonce', '');
        $signature = $request->header('X-Logivelle-Signature', '');
        if ($request->query->count() || str_contains(strtolower($request->header('Content-Type', '')), 'multipart') || ! preg_match('/^[0-9]{10}$/D', $ts) || abs(now()->timestamp - (int) $ts) > 120 ||
            ! preg_match('/^[a-f0-9]{32}$/D', $nonce) || ! preg_match('/^[a-f0-9]{128}$/D', $signature)
            || ! preg_match('/^[a-f0-9]{64}$/D', $key) || $request->getQueryString() !== null
            || ! $request->isMethod('POST') || $request->getRealMethod() !== 'POST') {
            self::deny('invalid_envelope', $target, 401, $project);
        }
        $message = implode("\n", ['logivelle-v1', 'POST', $request->getPathInfo(), $request->header('Content-Type', ''), hash('sha256', $request->bearerToken()), $ts, $nonce, hash('sha256', $request->getContent())]);
        if (! sodium_crypto_sign_verify_detached(hex2bin($signature), $message, hex2bin($key))) {
            self::deny('bad_signature', $target, 401, $project);
        }
        if (! DB::table('ingest_nonces')->insertOrIgnore(['digest' => hash('sha256', $key.':'.$nonce), 'expires_at' => now()->addMinutes(5)])) {
            self::deny('replay', $target, 409, $project);
        }
    }

    public static function agent(Request $request): object
    {
        abort_if(strlen($request->getContent()) > 524288, 413);
        $digest = hash('sha256', (string) $request->bearerToken());
        $agent = DB::table('agents')->where('digest', $digest)->first() ?? self::deny('invalid_token', 'agent');
        $target = 'agent:'.$agent->id;
        if ($agent->enroll_until) {
            if (! $request->is('api/v1/agents/enroll') || $agent->enroll_until <= now()->toDateTimeString()) {
                self::deny('enrollment_required', $target);
            }
            $key = $request->json('public_key');
            if (! $request->isJson() || ! is_string($key)) {
                self::deny('invalid_enrollment', $target);
            }
            self::verify($request, $key, $target);
            $changed = DB::table('agents')->where('id', $agent->id)->where('digest', $digest)->whereNull('signing_key')->where('enroll_until', '>', now())->update([
                'signing_key' => $key, 'digest' => hash('sha256', 'lv_id_'.$digest), 'enroll_until' => null,
            ]);
            abort_unless($changed, 409);
            Security::record('agent.enrolled', $target);
        } elseif ($request->is('api/v1/agents/enroll')) {
            self::deny('invalid_enrollment', $target);
        } elseif ($agent->signing_key) {
            self::verify($request, $agent->signing_key, $target);
        } elseif ($request->hasHeader('X-Logivelle-Signature')) {
            self::deny('unbound_key', $target);
        }

        return $agent;
    }

    private static function peer(Request $request): array
    {
        $peer = (string) $request->server('REMOTE_ADDR');
        $secret = (string) config('instance.ingest_proxy_secret');
        $proxies = array_filter(array_map('trim', explode(',', (string) config('instance.ingest_proxies'))));
        if ($proxies && IpUtils::checkIp($peer, $proxies)) {
            if (strlen($secret) < 32 || ! hash_equals($secret, (string) $request->header('X-Logivelle-Proxy'))) {
                self::deny('untrusted_proxy', 'proxy', 403);
            }
            $ip = $request->header('X-Logivelle-Client-IP');
            if (! filter_var($ip, FILTER_VALIDATE_IP)) {
                self::deny('invalid_proxy_ip', 'proxy', 403);
            }

            return [$ip, $request->header('X-Logivelle-Client-SHA256')];
        }
        $cert = $request->server('SSL_CLIENT_VERIFY') === 'SUCCESS' ? $request->server('SSL_CLIENT_CERT') : null;

        return [$peer, $cert ? openssl_x509_fingerprint($cert, 'sha256') : null];
    }

    public static function stream(Request $request, object $stream, ?object $agent): array
    {
        [$ip,$cert] = self::peer($request);
        $target = 'stream:'.$stream->id;
        $project = $stream->project_id;
        if (($stream->agents_only && ! $agent) || ($stream->source_networks && ! IpUtils::checkIp($ip, explode(',', $stream->source_networks)))) {
            self::deny('source_denied', $target, 403, $project);
        }
        $key = $agent?->signing_key;
        if (! $agent && ($stream->ingest_mode !== 'standard' || $request->hasHeader('X-Logivelle-Signature'))) {
            $key = $stream->signing_key;
            if (! $key) {
                self::deny('missing_identity', $target, 403, $project);
            }
            self::verify($request, $key, $target, $project);
        }
        if (! $key && $stream->ingest_mode !== 'standard') {
            self::deny('signature_required', $target, 403, $project);
        }
        $strict = $stream->ingest_mode === 'strict';
        if ($strict && (! $stream->client_cert || ! hash_equals($stream->client_cert, strtolower((string) $cert)))) {
            self::deny('certificate_denied', $target, 403, $project);
        }

        return ['source_ip' => $ip, 'source_agent' => $agent?->id, 'source_key' => $key ? hash('sha256', hex2bin($key)) : null,
            'source_auth' => $strict ? 'mtls' : ($key ? 'signed' : 'bearer')];
    }
}
