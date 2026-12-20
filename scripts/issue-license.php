<?php

// Run offline on the issuer's machine. Never copy the signing key to Logivelle.
if (PHP_SAPI !== 'cli' || $argc !== 5 || ! in_array($argv[2], ['Pro', 'Enterprise'], true) || ! filter_var($argv[3], FILTER_VALIDATE_URL) || ! ctype_digit($argv[4]) || (int) $argv[4] <= time()) {
    exit("Usage: php scripts/issue-license.php private.pem Pro|Enterprise APP_URL expiry_unix_seconds\n");
}
$key = openssl_pkey_get_private(file_get_contents($argv[1]));
if (! $key) {
    throw new RuntimeException('Invalid signing key');
}
$payload = base64_encode(json_encode(['plan' => $argv[2], 'url' => $argv[3], 'expires' => (int) $argv[4]], JSON_THROW_ON_ERROR));
if (! openssl_sign($payload, $signature, $key, OPENSSL_ALGO_SHA256)) {
    throw new RuntimeException('Signing failed');
}
echo $payload.'.'.base64_encode($signature).PHP_EOL;
