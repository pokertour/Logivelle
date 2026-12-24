<?php

namespace App;

use RuntimeException;
use Symfony\Component\Process\Process;

final class ArchiveCodec
{
    private const LIMIT = 8388608;

    public static function available(): bool
    {
        return function_exists('proc_open') && is_executable('/usr/bin/zstd');
    }

    public static function encode(string $json, string $codec): string
    {
        if (strlen($json) > self::LIMIT) {
            throw new RuntimeException('Archive exceeds size limit');
        }

        return match ($codec) {
            'gzip' => gzencode($json, 6),
            'zstd' => self::run($json, false),
            default => throw new RuntimeException('Unknown archive codec'),
        };
    }

    public static function decode(string $body, string $codec): string
    {
        return match ($codec) {
            'gzip' => gzdecode($body, self::LIMIT) ?: throw new RuntimeException('Invalid gzip archive'),
            'zstd' => self::run($body, true),
            default => throw new RuntimeException('Unknown archive codec'),
        };
    }

    private static function run(string $input, bool $decode): string
    {
        if (! self::available()) {
            throw new RuntimeException('Install zstd at /usr/bin/zstd');
        }
        $command = ['/usr/bin/zstd', '-q', '-c', '-T1', '-M8MB', $decode ? '-d' : '-3'];
        $process = new Process($command, null, ['ZSTD_CLEVEL' => false, 'ZSTD_NBTHREADS' => false], $input, 15);
        $output = '';
        // stop() and the Process destructor may drain more bytes after an exception.
        $overflow = false;
        $limit = self::LIMIT + ($decode ? 0 : 65536);
        try {
            $process->disableOutput()->mustRun(function ($type, $bytes) use (&$output, &$overflow, $limit) {
                if (!$overflow && $type === Process::OUT) {
                    if (strlen($output) + strlen($bytes) > $limit) {
                        $overflow = true;
                        throw new RuntimeException('Archive exceeds size limit');
                    }
                    $output .= $bytes;
                }
            });
        } finally {
            $process->stop(0);
        }

        return $output;
    }
}
