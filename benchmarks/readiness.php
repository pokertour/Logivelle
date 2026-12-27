<?php

use App\Operations;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! app()->environment('testing') || DB::getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:' || config('cache.default') !== 'array') {
    throw new RuntimeException('Use testing with in-memory SQLite and array cache');
}
Artisan::call('migrate', ['--force' => true]);
DB::table('projects')->insert(['name' => 'demo', 'quota' => 2000000]);
DB::table('streams')->insert(['name' => 'demo', 'project_id' => 1, 'digest' => hash('sha256', 'demo')]);
DB::table('issues')->insert(['stream_id' => 1, 'fingerprint' => 'sample']);
$small = in_array('--small', $argv, true);
DB::statement('PRAGMA hard_heap_limit='.($small ? 350000000 : 6200000000));
foreach ([100000, 1000000, 10000000] as $target) {
    if ($small && $target > 1000000) break;
    $start = hrtime(true);
    $prior = DB::table('events')->count();
    for ($offset = $prior; $offset < $target; $offset += 10000) {
        DB::statement("WITH RECURSIVE n(i) AS (SELECT 1 UNION ALL SELECT i+1 FROM n WHERE i<10000)
            INSERT INTO events(issue_id,received,environment,level,message,payload,http_status)
            SELECT 1,datetime('2026-01-01','+'||i||' seconds'),'production',
            CASE WHEN i%10=0 THEN 'warning' ELSE 'info' END,'checkout '||i,'{}',
            CASE WHEN i%10=0 THEN 429 ELSE 200 END FROM (SELECT i+? AS i FROM n)", [$offset]);
    }
    printf("%d rows, %.2fs additional seed, %.1f MiB\n", $target, (hrtime(true)-$start)/1e9,
        DB::selectOne('SELECT page_count*page_size AS bytes FROM pragma_page_count,pragma_page_size')->bytes/1048576);
    foreach (['level:warning AND status:429' => $target/10, 'message~checkout' => $target] as $expression => $expected) {
        $query = Operations::search(Operations::events(1), $expression);
        $times = [];
        for ($i=0; $i<4; $i++) {
            $start = hrtime(true);
            if ($query->count() !== (int)$expected) {
                throw new RuntimeException('Unexpected result count');
            }
            if ($i) $times[] = (hrtime(true)-$start)/1e6;
        }
        sort($times);
        printf("%s %.2f ms\n", $expression, $times[1]);
    }
}
if (PHP_OS_FAMILY === 'Linux') {
    printf("Peak process RSS %.1f MiB\n", getrusage()['ru_maxrss']/1024);
}
