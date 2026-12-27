<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class SourcePreview
{
    public function __invoke(Request $request, int $agent)
    {
        abort_unless($request->user()->admin, 403);
        $host = DB::table('agents')->find($agent) ?? abort(404);
        $key = "preview:$agent";
        $ticket = $request->input('ticket');
        if ($ticket !== null) {
            $request->validate(['ticket' => 'required|string|size:32']);
            $result = Cache::get("$key:$ticket:".auth()->id());

            return response()->json($result ?? ['status' => 'pending'])->header('Cache-Control', 'no-store');
        }
        $source = $request->validate(['source' => 'required|string|max:120'])['source'];
        abort_unless(version_compare($host->version ?? '0', '0.16.0', '>=') &&
            in_array($source, array_column(json_decode($host->catalog ?? '[]', true), 'source'), true), 409);
        $id = bin2hex(random_bytes(16));
        abort_unless(Cache::add($key, ['id' => $id, 'source' => $source, 'user' => auth()->id()], 120), 409);
        Security::record('agent.preview', 'agent:'.$agent);

        return ['ticket' => $id];
    }

    public static function sync(Request $request, int $agent): ?array
    {
        $key = "preview:$agent";
        $task = Cache::get($key);
        if (! $task) {
            return null;
        }
        if ($request->input('preview.id') === $task['id']) {
            $result = $request->validate([
                'preview' => 'required|array:id,status,duplicate,lines',
                'preview.status' => 'required|in:ok,missing,denied,unavailable',
                'preview.duplicate' => 'required|boolean',
                'preview.lines' => 'present|array|list|max:3',
                'preview.lines.*' => 'array:format,level,bytes',
                'preview.lines.*.format' => ['required', Rule::in(LogParser::formats())],
                'preview.lines.*.level' => 'required|in:unknown,debug,info,notice,warn,warning,error,critical,fatal',
                'preview.lines.*.bytes' => 'required|integer|min:0|max:16384',
            ])['preview'];
            Cache::put($key.':'.$task['id'].':'.$task['user'], $result, 60);
            Cache::forget($key);

            return null;
        }

        return ['id' => $task['id'], 'source' => $task['source']];
    }
}
