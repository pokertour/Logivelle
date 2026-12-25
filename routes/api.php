<?php

use App\Http\Controllers\Ingest;
use Illuminate\Support\Facades\Route;

Route::post('otlp/v1/logs', Ingest::class)->middleware('throttle:300,1');

Route::prefix('v1')->group(function () {
    Route::get('health', fn () => ['ok' => true]);
    foreach (['events', 'events/batch', 'heartbeat', 'checkins', 'deployments', 'logs', 'logs/batch', 'logs/ndjson'] as $path) {
        Route::post($path, Ingest::class)->middleware('throttle:300,1');
    }
});

Route::get('v1/read/{resource}', [\App\Http\Controllers\ReadData::class,'api'])
    ->whereIn('resource',['events','metadata','incidents'])->middleware('throttle:60,1,read');

Route::post('v1/agents/sync', [\App\Http\Controllers\Agents::class, 'sync'])->middleware('throttle:120,1,agent-sync');
Route::post('v1/agents/{route}/logs/batch', Ingest::class)->whereNumber('route')->middleware('throttle:300,1');

Route::post('v1/agents/enroll', function (\Illuminate\Http\Request $request) {
    \App\IngestionIdentity::agent($request);
    return response()->noContent();
})->middleware('throttle:10,1,enroll');
