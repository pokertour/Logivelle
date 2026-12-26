<?php

namespace App\Http\Controllers;

use App\Alerts;
use App\Incidents;
use App\LogParser;
use App\Operations;
use App\Security;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;

class Ingest
{
    public function __invoke(Request $request)
    {
        abort_if(strlen($request->getContent()) > 524288, 413);
        $managed = $request->is('api/v1/agents/*');
        if ($managed) {
            $agent = Agents::identify($request);
            $route = DB::table('agent_routes')->where('agent_id', $agent->id)->where('enabled', true)
                ->find($request->route('route')) ?? abort(403);
            $stream = DB::table('streams')->where('deleting', false)->find($route->stream_id) ?? abort(403);
        } else {
            $stream = DB::table('streams')->where('digest', hash('sha256', (string) $request->bearerToken()))->first();
        }
        $request->attributes->set('ingest_stream', $stream?->id);
        if (! $stream || (! $managed && $stream->key_expires_at && $stream->key_expires_at <= now()->toDateTimeString())) {
            \App\IngestionIdentity::deny('invalid_token', 'stream');
        }
        $project = DB::table('projects')->find($stream->project_id);
        abort_if(! $project || $project->paused, 403, 'Ingestion paused');
        $identity = \App\IngestionIdentity::stream($request,$stream,$agent ?? null);
        $id = $managed ? $request->json('delivery_id') : null;
        if ($id === null) {
            return $this->store($request, $stream, $project, $identity, $agent ?? null, $route ?? null);
        }

        // Authenticate every retry before looking up its receipt. A fresh signature
        // covers the same body, including the persistent delivery ID.
        abort_unless(is_string($id) && preg_match('/^[a-f0-9]{32}$/D', $id), 422);
        $key = ['route_id' => $route->id, 'delivery_id' => $id];
        $digest = hash('sha256', $request->getContent());

        return DB::transaction(function () use ($key, $digest, $request, $stream, $project, $identity, $agent, $route) {
            $receipts = DB::table('delivery_receipts');
            $created = $receipts->insertOrIgnore($key + ['digest' => $digest, 'created_at' => now()]);
            $receipts->where($key);
            if (! $created) {
                $saved = $receipts->lockForUpdate()->first();
                abort_unless($saved && hash_equals($saved->digest, $digest), 409);

                return response()->json(['accepted' => (int) $saved->accepted, 'excluded' => (int) $saved->excluded], 201);
            }

            $response = $this->store($request, $stream, $project, $identity, $agent, $route);
            if ($response->status() === 201) {
                $receipts->update($response->getData(true));
            } else {
                $receipts->delete();
            }

            return $response;
        }, 3);
    }

    private function store($request, $stream, $project, $identity, $agent, $route)
    {
        $managed = $agent !== null;
        if ($request->is('*/heartbeat')) {
            DB::table('streams')->where('id', $stream->id)->update(['heartbeat' => now()]);

            return response()->noContent();
        }
        if ($request->is('*/checkins', '*/deployments')) {
            abort_unless($request->isJson(), 415);
            if ($request->is('*/checkins')) {
                $ping = Validator::make($request->json()->all(), [
                    'name' => 'required|string|max:60',
                    'result' => 'required|in:ok,failed',
                ])->validate();
                $monitor = DB::table('monitors')->where(['stream_id' => $stream->id, 'kind' => 'cron', 'name' => $ping['name']])->first() ?? abort(404);
                DB::table('monitors')->where('id', $monitor->id)->update(['last_ping' => now(), 'failed' => $ping['result'] === 'failed']);

                return response()->noContent();
            }
            $data = Validator::make($request->json()->all(), [
                'release' => 'required|string|max:150',
                'environment' => 'required|string|max:80',
            ])->validate();
            abort_if(RateLimiter::increment('deploy:'.$stream->id, 60) > 10, 429);
            $data = LogParser::clean($data);
            Incidents::deployed($stream->id, $data);

            return response()->json(['accepted' => 1], 201);
        }
        $logs = $managed || $request->is('api/v1/logs*');
        $excluded = 0;
        if ($logs) {
            [$parsed,$excluded] = LogParser::receive($request, $stream);
            if (! $parsed) {
                return response()->json(['accepted' => 0, 'excluded' => $excluded], 201);
            }
            if ($managed) {
                $request->validate(['environment'=>'nullable|string|max:80', 'origin'=>'nullable|string|max:128']);
                foreach ($parsed as &$event) {
                    if ($request->filled('environment')) {
                        $event['environment'] = $request->input('environment');
                    }
                    $event['context']['_agent'] = ['id'=>$agent->id,'source'=>$route->source,'origin'=>$request->input('origin')];
                }
                unset($event);
            }
            $data = ['events' => $parsed];
        } else {
            abort_unless($request->isJson(), 415);
            $data = $request->json()->all();
            $data = $request->is('*/otlp/v1/logs')
                ? ['events' => \App\OtlpLogs::events($data)]
                : ($request->is('*/batch') ? $data : ['events' => [$data]]);
        }
        $events = Validator::make($data, [
            'events' => 'required|array|list|min:1|max:50',
            'events.*' => 'array:message,level,environment,release,request_id,http_status,context,tags,exception',
            'events.*.message' => 'required|string|max:4000',
            'events.*.level' => 'required|in:debug,info,notice,warning,error,critical,alert,emergency',
            'events.*.environment' => 'sometimes|required|string|max:80',
            'events.*.exception' => 'sometimes|array',
            'events.*.exception.class' => 'sometimes|string|max:255',
            'events.*.exception.file' => 'sometimes|string|max:1024',
            'events.*.exception.line' => 'sometimes|integer',
            'events.*.context' => 'sometimes|array',
            'events.*.tags' => 'sometimes|array',
            'events.*.request_id' => ['sometimes', 'string', 'regex:/^[a-zA-Z0-9._:-]{1,128}$/D'],
            'events.*.http_status' => 'sometimes|integer|between:100,599',
            'events.*.release' => 'sometimes|string|max:150',
        ])->validate()['events'];
        $bucket = 'ingest:'.$project->id;
        if (RateLimiter::increment($bucket, 60, count($events)) > $project->quota) {
            return response()->json(['message' => 'Quota atteint'], 429, ['Retry-After' => RateLimiter::availableIn($bucket), 'X-Logivelle-Split' => '1']);
        }
        $bytes = strlen($request->getContent());
        $fields = array_filter(array_map('trim', explode(',', Security::policy()->mask_fields)));
        [$results,$filtered] = DB::transaction(function () use ($stream, $events, $bytes, $logs, $fields, $project, $identity) {
            $rules = !$logs && $stream->native_rules ? json_decode($stream->native_rules, true, flags: JSON_THROW_ON_ERROR) : null;
            $policy = \App\Privacy::resolve(\App\Privacy::layers($project->id,$stream->id),$project->id,$stream->id);
            $privacy = new \App\Privacy($project->id,$policy);
            $geo = $policy['geo']==='Disabled' ? null : \App\Geo::open($stream->geo_path);
            $prepared = [];
            foreach ($events as $position => $raw) {
                $e = LogParser::clean($raw, 0, $fields);
                $columns = $rules ? \App\NativeRules::apply($e, $rules) : [];
                if ($geo && ($location = $geo->lookup(data_get($e, $stream->geo_path)))) {
                    $e['geo'] = $location;
                }
                $privacy->apply($e,$columns,$rules??[]);
                $env = $e['environment'] ?? 'production';
                $wire = intdiv($bytes,count($events)) + (int)($position < $bytes % count($events));
                $prepared[] = [\App\StreamRouting::fingerprint($e,$env),$e,$columns,$env,$wire];
            }
            $filtered = 0;
            $results = [];
            foreach (\App\StreamRouting::dispatch($stream,$prepared,$logs,$filtered) as [$destination,$batch]) {
                $results[] = [$destination,$this->persist($destination,$batch,$project,$identity,$logs)];
            }
            return [$results,$filtered];
        }, 3);
        foreach ($results as [$stream,$count]) {
            $this->notify($count,$project,$stream,$managed);
        }
        if ($request->is('*/otlp/v1/logs')) {
            return response()->json((object) []);
        }

        return response()->json(['accepted' => count($events)-$filtered, 'excluded' => $excluded+$filtered], 201);
    }

    private function persist($stream,$prepared,$project,$identity,$logs): array
    {
        $alerts = [0,0];
        // Lock existing fingerprints in a consistent order, once per batch.
        $known = DB::table('issues')->where('stream_id', $stream->id)
            ->whereIn('fingerprint', array_unique(array_column($prepared, 0)))
            ->orderBy('fingerprint')->lockForUpdate()->get()->keyBy('fingerprint');
        $rows = [];
        foreach ($prepared as [$hash, $e, $columns, $env, $wire]) {
            $issue = $known->get($hash);
            $created = false;
            if (!$issue) {
                $key = ['stream_id' => $stream->id, 'fingerprint' => $hash];
                $created = DB::table('issues')->insertOrIgnore($key);
                $issue = DB::table('issues')->where($key)->lockForUpdate()->first();
            }
            if (Incidents::receive($issue, $project, $e, (bool) $created)) {
                $alerts[1]++;
                $alerts[0] = max($alerts[0], in_array($e['level'], ['critical', 'alert', 'emergency'], true) ? 2 : 1);
            }
            // A repeated event must see updated incident state.
            $known->forget($hash);
            $payload = json_encode($e, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $rows[] = $identity + $columns + Operations::index($e) + ['wire_bytes' => $wire, 'json_bytes' => strlen($payload), 'parse_state' => $logs ? $e['context']['_parser'] : 'native', 'issue_id' => $issue->id, 'received' => now(), 'level' => $e['level'], 'environment' => $env, 'message' => $e['message'], 'payload' => $payload]
                + ['field_ip'=>null, 'field_user'=>null, 'field_category'=>null, 'original_level'=>null];
        }

        foreach (array_chunk($rows, 25) as $chunk) {
            DB::table('events')->insert($chunk);
        }

        return $alerts;
    }

    private function notify($count,$project,$stream,$managed): void
    {
        $notify = function () use ($count, $project, $stream) {
            if (empty($count[0])) return;
            Alerts::queue($project->id, $count[0] === 2, $stream->id, $count[1]);
            if ($project->alert && !Alerts::paused($project->id,$stream->id)) {
                try {
                    RateLimiter::attempt('alert:'.$project->id, 1, fn () => \App\Instance::raw("Nouvelle erreur sur {$project->name} / {$stream->name}. ".url('/'), fn ($m) => $m->to($project->alert)->subject('Logivelle · Nouvelle erreur')), 300);
                } catch (\Throwable $e) {
                    logger()->warning("Project alert delivery failed");
                }
            }
        };
        if (DB::transactionLevel() && $managed) {
            DB::afterCommit($notify);
        } else {
            $notify();
        }

    }
}
