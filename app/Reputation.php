<?php

namespace App;

final class Reputation
{
    // Match retained IPs locally. Never resolve a pseudonym or send it to a provider.
    public static function scores(): array
    {
        $path = config('instance.reputation');
        if (!$path || !is_file($path) || filemtime($path) < time() - 86400 || !($file = @fopen($path, 'rb'))) {
            return [];
        }
        $scores = [];
        try {
            for ($n = 0; $n < 50000 && ($line = fgets($file, 128)) !== false; $n++) {
                if (!str_ends_with($line, "\n") && !feof($file)) {
                    break;
                }
                $parts = explode(',', trim($line));
                if (count($parts) !== 2 || !filter_var($parts[0], FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)
                    || !preg_match('/^(?:[89][0-9]|100)$/D', $parts[1])) {
                    continue;
                }
                $ip = inet_ntop(inet_pton($parts[0]));
                $scores[$ip] = max($scores[$ip] ?? 0, (int) $parts[1]);
            }
        } finally {
            fclose($file);
        }

        return $scores;
    }
}
