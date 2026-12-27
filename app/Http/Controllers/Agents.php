<?php

namespace App\Http\Controllers;

use App\AgentSettings;
use App\Fleet;
use App\HybridSignature;
use App\IngestionIdentity;
use App\Instance;
use App\LogParser;
use App\Security;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class Agents
{
    public function index()
    {
        abort_unless(auth()->user()->admin, 403);
        $agents = DB::table('agents')->orderBy('name')->get(['id', 'name', 'version', 'inventory', 'catalog', 'docker_watch', 'diagnostics', 'ignored', 'desired_config', 'reported_config', 'seen', 'queued', 'dropped', 'policy', 'hour', 'weekday', 'updater', 'dedicated_to', 'signing_key', 'enroll_until', 'pq_key']);
        $routes = DB::table('agent_routes')->get()->groupBy('agent_id');
        $streams = DB::table('streams as s')->join('projects as p', 'p.id', 's.project_id')->where('s.deleting', false)->where('s.api_only', false)->orderBy('p.name')->orderBy('s.name')->get(['s.id', 's.name', 'p.name as project'])->keyBy('id');

        $release = Instance::get('agent_release');
        $projects = DB::table('projects')->pluck('name', 'id');
        $busy = DB::table('agent_jobs')->whereIn('state', ['queued', 'running'])->pluck('agent_id');
        $history = DB::table('agent_jobs as j')->join('agents as a', 'a.id', 'j.agent_id')->latest('j.id')->limit(30)->get(['a.name', 'j.*']);

        $templates=DB::table('collector_templates')->orderBy('name')->get();
        $automation=DB::table('collector_rules')->orderBy('id')->get();
        return view('account.agents', compact('templates','automation','busy', 'agents', 'routes', 'streams', 'projects', 'release', 'history'));
    }

    public function save(Request $request)
    {
        abort_unless(auth()->user()->admin, 403);
        $action = $request->validate(['action' => 'required|in:create,rotate,revoke,route,pause,resume,remove,ignore,restore,diagnose'])['action'];
        $hybrid = $request->boolean('hybrid');
        if ($hybrid && ! HybridSignature::available()) {
            throw ValidationException::withMessages(['hybrid' => __('OpenSSL 3.5+ required')]);
        }
        $token = ($hybrid ? 'lv_hybrid_' : 'lv_enroll_').bin2hex(random_bytes(32));
        $digest = hash('sha256', $token);
        if ($action === 'create') {
            $name = $request->validate(['name' => 'required|string|max:80|unique:agents'])['name'];
            $id = DB::table('agents')->insertGetId(compact('name', 'digest') + ['enroll_until' => now()->addHour()]);
        } else {
            $id = $request->integer('agent');
            $agent = DB::table('agents')->find($id) ?? abort(404);
            if ($action === 'revoke') {
                abort_unless($agent->name === $request->input('confirmation'), 422);
                DB::table('agents')->where('id', $id)->delete();
            } elseif ($action === 'rotate') {
                DB::table('agents')->where('id', $id)->update(['digest' => $digest, 'seen' => null, 'reported_config'=>null, 'enroll_until' => now()->addHour(), 'pq_key' => null, 'signing_key' => null, 'updater' => false]);
            } elseif (in_array($action, ['route', 'ignore', 'restore'], true)) {
                $source = $request->validate(['source' => 'required|string|max:120'])['source'];
                DB::transaction(function () use ($id, $source, $request, $action) {
                    $owner = DB::table('agents')->lockForUpdate()->find($id) ?? abort(404);
                    $pair = ['agent_id' => $id, 'source' => $source];
                    $ignored = json_decode($owner->ignored ?? '[]', true);
                    $present = in_array($source, json_decode($owner->inventory ?? '[]', true), true);
                    if (DB::table('agent_routes')->where($pair)->exists()) {
                        throw ValidationException::withMessages(['source' => __('Remove the existing route first.')]);
                    }
                    if ($action !== 'route') {
                        abort_unless($present || in_array($source, $ignored, true), 409);
                        $list = $action === 'ignore' ? array_unique([...$ignored, $source]) : array_diff($ignored, [$source]);
                        DB::table('agents')->where('id', $id)->update(['ignored' => json_encode(array_values($list))]);

                        return;
                    }
                    abort_if(in_array($source, $ignored, true), 409);
                    if (preg_match('/^(compose|docker|file|unit):/', $source)) {
                        abort_unless($present, 409);
                    }
                    $request->validate(['channel' => 'sometimes|in:both,stdout,stderr', 'history' => 'sometimes|integer|in:0,300,3600,86400']);
                    if ($request->input('stream_id') === 'new') {
                        abort_unless($present, 409);
                        $request->validate(['project' => 'required|integer', 'stream_name' => 'required|string|max:80', 'preset' => ['required', Rule::in(LogParser::formats())], 'hours' => 'nullable|integer|min:1|max:87600']);
                        $project = $request->integer('project');
                        abort_unless(DB::table('projects')->where('deleting', false)->lockForUpdate()->find($project), 409);
                        $request->validate(['stream_name' => [Rule::unique('streams', 'name')->where('project_id', $project)]]);
                        $stream = DB::table('streams')->insertGetId(['project_id' => $project, 'name' => $request->input('stream_name'), 'preset' => $request->input('preset'), 'retention_hours' => $request->input('hours'), 'agents_only' => true]);
                    } else {
                        $request->validate(['stream_id' => 'required|integer']);
                        $stream = $request->integer('stream_id');
                        $project = DB::table('streams')->where('deleting', false)->where('api_only', false)->lockForUpdate()->find($stream)?->project_id ?? abort(409);
                    }
                    abort_if($owner->dedicated_to && $owner->dedicated_to != $project, 403);
                    DB::table('agent_routes')->insert($pair + ['stream_id' => $stream, 'channel' => $request->input('channel', 'both'), 'history' => $request->integer('history')]);
                });
            } else {
                $route = DB::table('agent_routes')->where('agent_id', $id)->where('id', $request->integer('route'));
                abort_unless($route->exists(), 404);
                if ($action === 'diagnose') {
                    $route->increment('probe');
                } elseif ($action === 'remove') {
                    DB::transaction(function()use($route,$id){
                        $host=DB::table('agents')->lockForUpdate()->find($id)??abort(404);
                        $removed=$route->first()??abort(404);
                        $source=$removed->source;
                        $route->delete();
                        if($removed->automated || isset(\App\CollectorAutomation::matches($host)[$source])){
                            $ignored=json_decode($host->ignored??'[]',true);
                            DB::table('agents')->where('id',$id)->update(['ignored'=>json_encode([...$ignored,$source])]);
                        }
                    });
                } else {
                    $route->update(['enabled' => $action === 'resume']);
                }
            }
        }
        Security::record('agent.'.$action, 'agent:'.$id.'/route:'.$request->integer('route').'/stream:'.$request->integer('stream_id'));
        $response = redirect('/admin/agents')->with('toast', __('Saved'));
        if (in_array($action, ['create', 'rotate'])) {
            $response->with('agent_key', encrypt($token));
        }

        return $response;
    }

    public static function identify(Request $request)
    {
        return IngestionIdentity::agent($request);
    }

    public function sync(Request $request)
    {
        $agent = self::identify($request);
        $data = $request->validate(['updater' => 'sometimes|boolean', 'result' => 'nullable|array:id,state', 'result.id' => 'required_with:result|integer', 'result.state' => 'required_with:result|in:success,failed,rollback,rejected',
            'health' => 'sometimes|array|max:200', 'health.*' => 'array:id,queued,status,sent,probe', 'health.*.id' => 'required|integer', 'health.*.queued' => 'required|integer|min:0', 'health.*.status' => 'required|in:running,missing,paused,unavailable,denied,delayed', 'health.*.sent' => 'nullable|integer|min:0|max:4102444800', 'health.*.probe' => 'required|integer|min:0', 'version' => 'required|string|max:32', 'catalog' => 'sometimes|array|list|max:1000', 'catalog.*' => 'array:source,kind,name,image,project,state', 'catalog.*.source' => 'required|string|max:120', 'catalog.*.name' => 'required|string|max:128', 'catalog.*.kind' => 'required|in:docker,journald,file', 'catalog.*.image' => 'nullable|string|max:160', 'catalog.*.state' => 'nullable|string|max:32', 'catalog.*.project' => 'nullable|string|max:100',
            'sources' => 'present|array|list|max:1000', 'sources.*' => 'string|max:120', 'queued' => 'required|integer|min:0', 'dropped' => 'required|integer|min:0']);
        DB::table('agents')->where('id', $agent->id)->update(['reported_config'=>AgentSettings::report($request),'updater' => $data['updater'] ?? false, 'seen' => now(), 'version' => $data['version'], 'catalog' => json_encode($data['catalog'] ?? []), 'inventory' => json_encode($data['sources'], JSON_THROW_ON_ERROR), 'queued' => $data['queued'], 'dropped' => $data['dropped']]);

        foreach ($data['health'] ?? [] as $health) {
            DB::table('agent_routes')->where('agent_id', $agent->id)->where('id', $health['id'])->update(['health' => json_encode($health)]);
        }
        $receipt = $request->has('diagnostics') ? \App\CollectorDiagnostics::receive($agent->id,$request->array('diagnostics')) : null;
        $job = Fleet::sync($agent, $data);
        if (($job['kind'] ?? null) === 'update') {
            $release = Instance::get('agent_release');
            if (($release['version'] ?? null) === $job['target']) {
                $job += array_intersect_key($release, array_flip(['bundle', 'attestation']));
            }
        }

        return ['preview'=>\App\SourcePreview::sync($request,$agent->id),'diagnostic_receipt'=>$receipt,'runtime_settings'=>array_intersect_key(AgentSettings::current($agent),array_flip(['values','revision'])),'job' => $job, 'agent' => $agent->id, 'routes' => DB::table('agent_routes')->where('agent_id', $agent->id)->get(['id', 'source', 'enabled', 'generation', 'probe', 'channel', 'history'])];
    }
}
