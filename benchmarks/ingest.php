<?php

use App\Archive;
use App\Http\Controllers\Ingest;
use App\Operations;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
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
$start = microtime(true);
$controller = new Ingest;
$total = (int) ($argv[1] ?? 1000000);
if ($total < 50 || $total % 50 !== 0 || $total > 1000000) {
    throw new InvalidArgumentException('Expected 50 to 1000000 events in multiples of 50');
}
for ($n = 0; $n < $total; $n += 50) {
    $events = [];
    for ($i = $n; $i < $n + 50; $i++) {
        $events[] = ['message' => 'checkout '.($i % 100), 'level' => $i % 10 ? 'info' : 'warning', 'http_status' => $i % 10 ? 200 : 429, 'context' => ['duration_ms' => $i % 1000]];
    }
    $body = json_encode(compact('events'));
    $response = $controller(Request::create('/api/v1/events/batch', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer demo'], $body));
    if ($response->getStatusCode() !== 201 || $response->getData()->accepted !== 50) {
        throw new RuntimeException($response->getContent());
    }
    $count = $n + 50;
    if ($count % 10000 === 0) {
        echo $count.' '.round(microtime(true) - $start, 2)." s\n";
    }
    if ($count !== 100000 && $count !== $total) {
        continue;
    }
    $elapsed = microtime(true) - $start;
    if (DB::table('events')->count() !== $count) {
        throw new RuntimeException('Count mismatch');
    }
    printf("%.0f events/s, %.1f MiB SQLite, %.1f MiB peak RSS\n", $count / $elapsed, DB::scalar('pragma page_count') * DB::scalar('pragma page_size') / 1048576, getrusage()['ru_maxrss'] / 1024);
    foreach (['level:warning AND status:429', 'context.duration_ms>950', 'level:warning AND context.duration_ms>950'] as $s) {
        $q = Operations::search(Operations::events(1)->where('e.received', '>=', now()->subDays(30)), $s);
        $t = microtime(true);
        $hits = $q->count();
        echo "$s $hits ".round((microtime(true) - $t) * 1000, 1)."ms\n";
    }
    $start = microtime(true) - $elapsed;
}

if (($argv[2] ?? '') === '--compact') {
    $time = microtime(true);
    if (Archive::compact($total) || Archive::stats(1)->pending) {
        throw new RuntimeException('Compaction incomplete');
    }
    $stats = Archive::stats(1);
    printf("Compaction %.1f s, %d payload bytes to %d gzip bytes (%.1f%% saved)\n",
        microtime(true) - $time, $stats->packed, $stats->compressed, 100 * (1 - $stats->compressed / $stats->packed));
}
