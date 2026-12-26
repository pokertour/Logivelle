<?php

namespace App;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class Readiness
{
    /** Only static labels and boolean outcomes may be printed. */
    public static function checks(bool $runtime): array
    {
        $checks = [
            'production settings' => fn () => app()->environment('production') && !config('app.debug'),
            'application key' => fn () => app('encrypter')->decryptString(app('encrypter')->encryptString('ready')) === 'ready',
            'database connection' => fn () => DB::selectOne('SELECT 1 AS ready')->ready == 1,
            'schema up to date' => function () {
                $files = app('migrator')->getMigrationFiles(database_path('migrations'));
                return Schema::hasTable('migrations') && !array_diff(array_keys($files), app('migration.repository')->getRan());
            },
            'storage writable' => fn () => is_writable(storage_path('framework/views')) && is_writable(storage_path('logs'))
                && (DB::getDriverName() !== 'sqlite' || (is_writable(DB::connection()->getDatabaseName()) && is_writable(dirname(DB::connection()->getDatabaseName())))),
            'session encryption' => fn () => config('session.encrypt') === true,
            'archive status' => fn () => !DB::table('projects')->whereNotNull('archive_failure')->exists(),
        ];
        if ($runtime) {
            $checks['active administrator'] = fn () => Models\User::where('admin',true)->exists();
            $checks['scheduler heartbeat'] = function () {
                $last = cache('scheduler.last');
                return is_numeric($last) && now()->timestamp - $last >= 0 && now()->timestamp - $last <= 180;
            };
        }
        $outcomes = [];
        foreach ($checks as $name=>$check) {
            try {
                $outcomes[$name] = (bool)$check();
            } catch (Throwable) {
                $outcomes[$name] = false;
            }
        }
        return $outcomes;
    }
}
