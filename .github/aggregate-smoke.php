<?php

use App\Operations;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

DB::beginTransaction();
try {
    $project = DB::table('projects')->insertGetId(['name' => 'query-'.bin2hex(random_bytes(6))]);
    $stream = DB::table('streams')->insertGetId(['project_id' => $project, 'name' => 'synthetic', 'digest' => hash('sha256', random_bytes(16))]);
    $issue = DB::table('issues')->insertGetId(['stream_id' => $stream, 'fingerprint' => hash('sha256', 'synthetic')]);
    $start = CarbonImmutable::now('UTC')->startOfMinute()->subMinutes(2);
    foreach (['info', 'warning', 'error'] as $level) {
        DB::table('events')->insert(['issue_id' => $issue, 'received' => $start->addMinute(), 'environment' => 'test', 'level' => $level, 'message' => 'synthetic', 'payload' => '{}', 'wire_bytes' => 120]);
    }
    $base = Operations::events($project)->join('projects as p', 'p.id', 's.project_id');
    $slot = Operations::intervals($base, $start, 60)->sole();
    $streamStats = Operations::volumeByStream($project)->sole();
    if ((int) $slot->slot !== 1 || (int) $slot->amount !== 3 || (int) $slot->warnings !== 1 || (int) $slot->informational !== 1 || (int) $streamStats->weekly !== 360) {
        throw new RuntimeException('Unexpected dashboard totals');
    }
    echo DB::getDriverName()." dashboard aggregation passed\n";
} finally {
    DB::rollBack();
}
