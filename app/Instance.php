<?php

namespace App;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

class Instance
{
    public static function get(string $name): array
    {
        $value = DB::table('instance_options')->where('name', $name)->value('value');

        return $value ? decrypt($value) : [];
    }

    public static function put(string $name, array $data): void
    {
        DB::table('instance_options')->updateOrInsert(['name' => $name], ['value' => encrypt($data)]);
    }

    public static function check(): bool
    {
        $client = Http::acceptJson()->withoutRedirecting()->timeout(6)->connectTimeout(3);
        if ($token = config('instance.github')) {
            $client = $client->withToken($token);
        }
        $tag = rescue(fn () => $client->get('https://api.github.com/repos/pokertour/Logivelle/releases/latest')->throw()->json('tag_name'), null, false);
        $ok = is_string($tag) && preg_match('/^v\d+\.\d+\.\d+$/D', $tag);
        self::put('updates', ['checked' => now()->toDateTimeString(), 'ok' => (bool) $ok, 'tag' => $ok ? $tag : (self::get('updates')['tag'] ?? null)]);

        return (bool) $ok;
    }

    public static function license(string $token): array
    {
        if (! $token || ! config('instance.public_key')) {
            return [];
        }

        return rescue(function () use ($token) {
            [$payload,$signature] = array_pad(explode('.', $token, 2), 2, '');
            $key = openssl_pkey_get_public(base64_decode(config('instance.public_key'), true));
            if (! $key || openssl_verify($payload, base64_decode($signature, true), $key, OPENSSL_ALGO_SHA256) !== 1) {
                return [];
            }
            $data = json_decode(base64_decode($payload, true), true, 8, JSON_THROW_ON_ERROR);

            return in_array($data['plan'] ?? null, ['Pro', 'Enterprise'], true) && ($data['url'] ?? null) === config('app.url') && is_int($data['expires'] ?? null) && $data['expires'] > now()->timestamp ? $data : [];
        }, [], false);
    }

    public static function plan(): string
    {
        return self::license(self::get('license')['token'] ?? '')['plan'] ?? 'Community';
    }

    public static function limit(): int
    {
        return match (self::plan()) {
            'Enterprise' => 100,'Pro' => 20,default => 3
        };
    }

    public static function mailEnabled(): bool
    {
        return self::get('smtp') !== [] || ! in_array(config('mail.default'), ['array', 'log']);
    }

    public static function raw($text, $callback)
    {
        $smtp = self::get('smtp');
        if (! $smtp) {
            return Mail::raw($text, $callback);
        }
        $mailer = Mail::build(['transport' => 'smtp', 'timeout' => 8, 'require_tls' => true] + $smtp);
        $mailer->alwaysFrom($smtp['from'],'Logivelle');

        return $mailer->raw($text,$callback);
    }
}
