<?php

namespace App\Support;

final class Logivelle
{
    public static function route(string $stream, string $message, string $level = 'info'): bool
    {
        if (!preg_match('/^[a-z][a-z0-9_]*$/D', $stream)) {
            return false;
        }
        $key = getenv('LOGIVELLE_KEY_'.strtoupper($stream));

        return $key !== false && $key !== '' && self::send($message, $level, null, $key);
    }

    public static function send(string $message, string $level = 'info', ?string $url = null, ?string $key = null, ?string $environment = null): bool
    {
        $url ??= getenv('LOGIVELLE_URL') ?: '';
        $key ??= getenv('LOGIVELLE_KEY') ?: '';
        $environment ??= getenv('APP_ENV') ?: 'production';
        if (! $url || ! $key || $message === '') {
            return false;
        }

        try {
            $client = curl_init(rtrim($url, '/').'/api/v1/events');
            curl_setopt_array($client, [
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'Authorization: Bearer '.$key,
                ],
                CURLOPT_POSTFIELDS => json_encode(compact('level', 'message', 'environment'), JSON_THROW_ON_ERROR),
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_CONNECTTIMEOUT_MS => 500,
                CURLOPT_TIMEOUT_MS => 2000,
                CURLOPT_RETURNTRANSFER => true,
            ]);

            return curl_exec($client) !== false && curl_getinfo($client, CURLINFO_RESPONSE_CODE) === 201;
        } catch (\Throwable) {
            return false;
        }
    }
}
