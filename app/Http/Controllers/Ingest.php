<?php

namespace App\Http\Controllers;

use App\Alerts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;

class Ingest
{
    public function __invoke(Request $request)
    {
        abort_if(strlen($request->getContent()) > 524288, 413);
        $stream = DB::table('streams')->where('digest', hash('sha256', (string) $request->bearerToken()))->first();
        abort_unless($stream, 401);
        if ($request->is('*/heartbeat')) {
            DB::table('streams')->where('id', $stream->id)->update(['heartbeat' => now()]);

            return response()->noContent();
        }
        abort_unless($request->isJson(), 415);
        $data = $request->json()->all();
        $data = $request->is('*/batch') ? $data : ['events' => [$data]];
        $events = Validator::make($data, [
            'events' => 'required|array|list|min:1|max:50',
            'events.*' => 'array:message,level,environment,release,context,tags,exception',
            'events.*.message' => 'required|string|max:4000',
            'events.*.level' => 'required|in:debug,info,notice,warning,error,critical,alert,emergency',
            'events.*.environment' => 'sometimes|required|string|max:80',
            'events.*.exception' => 'sometimes|array',
            'events.*.exception.class' => 'sometimes|string|max:255',
            'events.*.exception.file' => 'sometimes|string|max:1024',
            'events.*.exception.line' => 'sometimes|integer',
            'events.*.context' => 'sometimes|array',
            'events.*.tags' => 'sometimes|array',
            'events.*.release' => 'sometimes|string|max:150',
        ])->validate()['events'];
        $project = DB::table('projects')->find($stream->project_id);
        $bucket = 'ingest:'.$project->id;
        if (RateLimiter::increment($bucket, 60, count($events)) > $project->quota) {
            return response()->json(['message' => 'Quota atteint'], 429, ['Retry-After' => RateLimiter::availableIn($bucket)]);
        }
        $count = DB::transaction(function () use ($stream, $events) {
            $alerts = 0;
            foreach ($events as $raw) {
                $e = $this->clean($raw);
                $env = $e['environment'] ?? 'production';
                $ex = $e['exception'] ?? [];
                $hash = hash('sha256', json_encode([$env, $e['level'], $e['message'], $ex['class'] ?? null, $ex['file'] ?? null, $ex['line'] ?? null]));
                $key = ['stream_id' => $stream->id, 'fingerprint' => $hash];
                $created = DB::table('issues')->insertOrIgnore($key);
                $issue = DB::table('issues')->where($key)->lockForUpdate()->first();
                if ($issue->status === 'resolved') {
                    DB::table('issues')->where('id', $issue->id)->update(['status' => 'open']);
                }
                if (($created || $issue->status === 'resolved') && in_array($e['level'], ['error', 'critical', 'alert', 'emergency'])) {
                    $alerts = max($alerts, $e['level'] === 'error' ? 1 : 2);
                }
                DB::table('events')->insert(['issue_id' => $issue->id, 'received' => now(), 'level' => $e['level'], 'environment' => $env, 'message' => $e['message'], 'payload' => json_encode($e, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
            }

            return $alerts;
        }, 3);
        if ($count) {
            Alerts::queue($project->id, $count === 2);
        }
        if ($count && $project->alert) {
            try {
                RateLimiter::attempt('alert:'.$project->id, 1, fn () => Mail::raw("Nouvelle erreur sur {$project->name} / {$stream->name}. ".url('/'), fn ($m) => $m->to($project->alert)->subject('Logivelle · Nouvelle erreur')), 300);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return response()->json(['accepted' => count($events)], 201);
    }

    private function clean($value, $depth = 0)
    {
        if ($depth > 12) {
            return '[…]';
        }
        if (is_array($value)) {
            foreach ($value as $key => $v) {
                $value[$key] = preg_match('/password|passwd|secret|authorization|cookie|token|api[-_]?key|credential/i', $key) ? '[masqué]' : $this->clean($v, $depth + 1);
            }
        } elseif (is_string($value)) {
            $value = preg_replace('/(Bearer\s+|(?:password|token|secret|api_key)=)[^\s&]+/i', '$1[masqué]', $value);
        }

        return $value;
    }
}
