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
DB::statement("WITH RECURSIVE n(i) AS (SELECT 1 UNION ALL SELECT i+1 FROM n WHERE i < 1000000)
    INSERT INTO events(issue_id, received, environment,level,message,payload,http_status,facets)
    SELECT 1,datetime('now','-'||cast((1000000-i)*2.592 as integer)||' seconds'),'production',
        case when i%10=0 then 'warning' else 'info' end,'checkout '||i,'{}',
        case when i%10=0 then 429 else 200 end,json_object('context.duration_ms',cast(i%1000 as text))
    FROM n");
$anchor = \Carbon\CarbonImmutable::parse(DB::table('events')->max('received'), 'UTC');
$window = $anchor->subDays(30);
foreach ([1, 30] as $days) {
    $base = Operations::events(1)->where('e.received', '>=', $anchor->subDays($days));
    $expected = null;
    foreach (['baseline' => (clone $base)->where('e.http_status', 429),
        'explorer' => Operations::search(clone $base, 'status:429')] as $name => $query) {
        $times = [];
        for ($i = 0; $i < 4; $i++) {
            $start = hrtime(true);
            $hits = $query->count();
            $expected ??= $hits;
            if ($hits !== $expected) {
                throw new RuntimeException('Status counts differ');
            }
            if ($i) {
                $times[] = (hrtime(true)-$start)/1000000;
            }
        }
        sort($times);
        printf("%d days %s %d matches %.2f ms\n",$days,$name,$hits,$times[1]);
    }
}
foreach (['indexed', 'without index'] as $mode) {
    if ($mode === 'without index') {
        DB::statement('DROP INDEX events_status_window');
    }
    DB::statement('ANALYZE');
    foreach (['level:warning AND status:429' => 100000, 'level:warning AND context.duration_ms>950' => 4000, 'context.duration_ms>950' => 49000, 'message~checkout' => 1000000] as $expression => $expected) {
        $query = Operations::search(Operations::events(1)->where('e.received', '>=', $window), $expression);
        $times = [];
        for ($i = 0; $i < 4; $i++) {
            $start = hrtime(true);
            $hits = $query->count();
            if ($i) {
                $times[] = (hrtime(true) - $start) / 1000000;
            }
        }
        if ($hits !== $expected) {
            throw new RuntimeException('Incorrect match count');
        }
        sort($times);
        printf("%s %s %d matches %.1f ms\n", $mode, $expression, $hits, $times[1]);
    }
}
