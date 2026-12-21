<?php

namespace App;

use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

class Snapshot
{
    public static function create(string $file, ?string $source = null): void
    {
        if (! str_starts_with($file, '/') || ! is_dir(dirname($file)) || file_exists($file)) {
            throw new RuntimeException('Use a new absolute destination path.');
        }
        if ($source === null && DB::getDriverName() !== 'sqlite') {
            throw new RuntimeException('SQLite required.');
        }
        if ($source !== null && ! is_file($source)) {
            throw new RuntimeException('Missing backup.');
        }
        $temp = tempnam(dirname($file), '.lv-');
        if (! $temp) {
            throw new RuntimeException('Cannot write snapshot.');
        }
        try {
            $pdo = $source === null ? DB::connection()->getPdo() : new PDO('sqlite:'.$source);
            $pdo->exec('VACUUM INTO '.$pdo->quote($temp));
            $copy = new PDO('sqlite:'.$temp);
            $copy->exec('PRAGMA trusted_schema=OFF');
            if ($source === null) {
                $copy->exec('CREATE TABLE snapshot_proof (proof TEXT)');
                $copy->prepare('INSERT INTO snapshot_proof VALUES (?)')->execute([encrypt('logivelle:'.config('app.version'))]);
                $copy->beginTransaction();
                $save = $copy->prepare('UPDATE log_blocks SET destination_id=NULL, body=CAST(? AS BLOB) WHERE id=?');
                // Load each referenced external object into the portable copy.
                $copy->exec('DELETE FROM log_blocks WHERE NOT EXISTS (SELECT 1 FROM events WHERE events.block_id=log_blocks.id)');
                $last = 0;
                while ($block = $copy->query('SELECT * FROM log_blocks WHERE id > '.(int) $last.' ORDER BY id LIMIT 1')->fetchObject()) {
                    $last = $block->id;
                    $body = Archive::read($block);
                    if ($block->destination_id) {
                        $save->execute([$body, $last]);
                    }
                }
                $copy->commit();
            } else {
                if (decrypt($copy->query('SELECT proof FROM snapshot_proof')->fetchColumn()) !== 'logivelle:'.config('app.version')) {
                    throw new RuntimeException('Use the original release and APP_KEY.');
                }
                $copy->exec('DROP TABLE snapshot_proof');
                foreach (['sessions', 'cache', 'cache_locks', 'password_reset_tokens', 'oauth_auth_codes', 'oauth_refresh_tokens', 'oauth_access_tokens'] as $table) {
                    $copy->exec("DELETE FROM $table");
                }
                $copy->exec('UPDATE users SET remember_token=NULL, session_version=session_version+1');
            }
            if ($copy->query('PRAGMA integrity_check')->fetchColumn() !== 'ok' || $copy->query('PRAGMA foreign_key_check')->fetch()) {
                throw new RuntimeException('Invalid database.');
            }
            $rows = $copy->query('SELECT body,checksum FROM log_blocks');
            while ($row = $rows->fetchObject()) {
                if (hash('sha256', $row->body) !== $row->checksum) {
                    throw new RuntimeException('Invalid block.');
                }
            }
            if (! link($temp, $file)) {
                throw new RuntimeException('Cannot publish snapshot.');
            }
        } finally {
            if (is_file($temp)) {
                unlink($temp);
            }
        }
    }
}
