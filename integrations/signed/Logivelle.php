<?php

namespace App\Support;

final class Logivelle
{
    public static function route(string $stream, string $message, string $level = 'info'): bool
    {
        if (!preg_match('/^[a-z][a-z0-9_]*$/D', $stream)) return false;
        return self::send($message, $level, null, getenv('LOGIVELLE_KEY_'.strtoupper($stream)) ?: '', null, $stream);
    }

    public static function send(string $message, string $level = 'info', ?string $url = null,
        ?string $key = null, ?string $environment = null, string $stream = '__DEFAULT__'): bool
    {
        $key ??= getenv('LOGIVELLE_KEY') ?: '';
        $url ??= getenv('LOGIVELLE_URL') ?: '';
        $environment ??= getenv('APP_ENV') ?: 'production';
        if (!$key || !$url || strpbrk($key.$url, "\r\n") !== false) return false;
        try {
            $input = $key."\n".$url."\n".json_encode(compact('message','level','environment'), JSON_THROW_ON_ERROR);
            $proc = proc_open(['bash', __DIR__.'/send.sh', $stream],
                [['pipe','r'],['file','/dev/null','w'],['file','/dev/null','w']], $pipes);
            if (!is_resource($proc)) return false;
            $written = fwrite($pipes[0], $input);
            fclose($pipes[0]);
            return proc_close($proc) === 0 && $written === strlen($input);
        } catch (\Throwable) {
            return false;
        }
    }
}
