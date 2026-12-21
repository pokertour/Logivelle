<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Ingest;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class IngestCounters
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        if ($request->isMethod('POST') && $request->route()?->getControllerClass() === Ingest::class) {
            $key = ['hour' => now()->startOfHour(), 'stream_id' => $request->attributes->get('ingest_stream') ?? 0, 'status' => $response->getStatusCode()];
            rescue(fn () => DB::table('ingest_counts')->upsert([$key + ['hits' => 1]], array_keys($key), ['hits' => DB::raw('ingest_counts.hits + 1')]));
        }

        return $response;
    }
}
