<?php

use App\Http\Controllers\Ingest;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('health', fn () => ['ok' => true]);
    foreach (['events', 'events/batch', 'heartbeat', 'checkins', 'deployments', 'logs', 'logs/batch', 'logs/ndjson'] as $path) {
        Route::post($path, Ingest::class)->middleware('throttle:300,1');
    }
});

Route::get('v1/read/{resource}', [\App\Http\Controllers\ReadData::class,'api'])
    ->whereIn('resource',['events','metadata','incidents'])->middleware('throttle:60,1,read');
