<?php

use App\Http\Controllers\Ingest;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('health', fn () => ['ok' => true]);
    foreach (['events', 'events/batch', 'heartbeat', 'checkins', 'deployments', 'logs', 'logs/batch', 'logs/ndjson'] as $path) {
        Route::post($path, Ingest::class)->middleware('throttle:300,1');
    }
});
