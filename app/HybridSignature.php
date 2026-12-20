<?php

namespace App;

use Symfony\Component\Process\Process;

final class HybridSignature
{
    // DER SubjectPublicKeyInfo header for id-ml-dsa-65 (FIPS 204).
    private const SPKI = '308207b2300b0609608648016503040312038207a100';

    public static function validKey(string $key): bool
    {
        $raw = base64_decode($key, true);

        return $raw !== false && strlen($raw) === 1952 && base64_encode($raw) === $key;
    }

    public static function available(): bool
    {
        $cmd = new Process(['/usr/bin/openssl', 'list', '-signature-algorithms']);

        return $cmd->setTimeout(3)->run() === 0 && str_contains($cmd->getOutput(), 'ML-DSA-65');
    }

    public static function verify(string $key, string $message, string $encoded): bool
    {
        $sig = base64_decode($encoded, true);
        if (! self::validKey($key) || $sig === false || strlen($sig) !== 3309 || base64_encode($sig) !== $encoded) {
            return false;
        }
        $dir = sys_get_temp_dir().'/lv-'.bin2hex(random_bytes(16));
        if (! mkdir($dir, 0700)) {
            return false;
        }
        $files = ['key' => hex2bin(self::SPKI).base64_decode($key), 'message' => $message, 'signature' => $sig];
        try {
            foreach ($files as $name => $data) {
                if (file_put_contents("$dir/$name", $data) !== strlen($data)) {
                    return false;
                }
            }
            $cmd = new Process(['/usr/bin/openssl', 'pkeyutl', '-verify', '-rawin', '-pubin', '-keyform', 'DER', '-inkey', "$dir/key", '-in', "$dir/message", '-sigfile', "$dir/signature"]);

            return $cmd->setTimeout(3)->run() === 0;
        } finally {
            foreach (array_keys($files) as $name) {
                if (is_file("$dir/$name")) {
                    unlink("$dir/$name");
                }
            }
            rmdir($dir);
        }
    }
}
