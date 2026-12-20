<?php

namespace App\Http\Controllers;

use App\Fleet;
use App\Instance;
use App\Security;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class Agents
{
    public function index()
    {
        abort_unless(auth()->user()->admin, 403);
        $agents = DB::table('agents')->orderBy('name')->get(['id', 'name', 'version', 'inventory', 'seen', 'queued', 'dropped', 'policy', 'hour', 'weekday', 'updater', 'dedicated_to','signing_key','enroll_until','pq_key']);
        $routes = DB::table('agent_routes')->get()->groupBy('agent_id');
        $streams = DB::table('streams as s')->join('projects as p', 'p.id', 's.project_id')->where('s.deleting', false)->orderBy('p.name')->orderBy('s.name')->get(['s.id', 's.name', 'p.name as project'])->keyBy('id');

        $release = Instance::get('agent_release');
        $projects = DB::table('projects')->pluck('name', 'id');
        $busy = DB::table('agent_jobs')->whereIn('state', ['queued','running'])->pluck('agent_id');
        $history = DB::table('agent_jobs as j')->join('agents as a', 'a.id', 'j.agent_id')->latest('j.id')->limit(30)->get(['a.name', 'j.*']);

        return view('account.agents', compact('busy', 'agents', 'routes', 'streams', 'projects', 'release', 'history'));
    }

    public function save(Request $request)
    {
        abort_unless(auth()->user()->admin, 403);
        $action = $request->validate(['action' => 'required|in:create,rotate,revoke,route,pause,resume,remove'])['action'];
        $hybrid = $request->boolean('hybrid');
        if ($hybrid && !\App\HybridSignature::available()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['hybrid'=>__('OpenSSL 3.5+ required')]);
        }
        $token = ($hybrid ? 'lv_hybrid_' : 'lv_enroll_').bin2hex(random_bytes(32));
        $digest = hash('sha256', $token);
        if ($action === 'create') {
            $name = $request->validate(['name' => 'required|string|max:80|unique:agents'])['name'];
            $id = DB::table('agents')->insertGetId(compact('name', 'digest')+['enroll_until'=>now()->addHour()]);
        } else {
            $id = $request->integer('agent');
            $agent = DB::table('agents')->find($id) ?? abort(404);
            if ($action === 'revoke') {
                abort_unless($agent->name === $request->input('confirmation'), 422);
                DB::table('agents')->where('id', $id)->delete();
            } elseif ($action === 'rotate') {
                DB::table('agents')->where('id', $id)->update(['digest'=>$digest,'seen'=>null,'enroll_until'=>now()->addHour(),'pq_key'=>null,'signing_key'=>null,'updater'=>false]);
            } elseif ($action === 'route') {
                $data = $request->validate(['source' => 'required|string|max:120', 'stream_id' => 'required|integer|exists:streams,id']);
                abort_if(DB::table('streams')->where('id', $data['stream_id'])->value('deleting'), 409);
                $pair = ['agent_id' => $id, 'source' => $data['source']];
                if (DB::table('agent_routes')->where($pair)->exists()) {
                    return back()->withErrors(['source' => __('Remove the existing route first.')]);
                }
                DB::transaction(function () use ($id, $pair, $data) {
                    $owner = DB::table('agents')->lockForUpdate()->find($id) ?? abort(404);
                    abort_if($owner->dedicated_to && $owner->dedicated_to !== DB::table('streams')->where('id', $data['stream_id'])->value('project_id'), 403);
                    DB::table('agent_routes')->insert($pair + ['stream_id' => $data['stream_id']]);
                });
            } else {
                $route = DB::table('agent_routes')->where('agent_id', $id)->where('id', $request->integer('route'));
                abort_unless($route->exists(), 404);
                if ($action === 'remove') {
                    $route->delete();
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
        return \App\IngestionIdentity::agent($request);
    }

    public function sync(Request $request)
    {
        $agent = self::identify($request);
        $data = $request->validate(['updater' => 'sometimes|boolean', 'result' => 'nullable|array:id,state', 'result.id' => 'required_with:result|integer', 'result.state' => 'required_with:result|in:success,failed,rollback,rejected',
            'health' => 'sometimes|array|max:200', 'health.*' => 'array:id,queued,status,sent,probe', 'health.*.id' => 'required|integer', 'health.*.queued' => 'required|integer|min:0', 'health.*.status' => 'required|in:running,missing,paused,unavailable,denied,delayed', 'health.*.sent' => 'nullable|integer|min:0|max:4102444800', 'health.*.probe' => 'required|integer|min:0', 'version' => 'required|string|max:32', 'sources' => 'present|array|list|max:200', 'sources.*' => 'string|max:120', 'queued' => 'required|integer|min:0', 'dropped' => 'required|integer|min:0']);
        DB::table('agents')->where('id', $agent->id)->update(['updater' => $data['updater'] ?? false, 'seen' => now(), 'version' => $data['version'], 'inventory' => json_encode($data['sources'], JSON_THROW_ON_ERROR), 'queued' => $data['queued'], 'dropped' => $data['dropped']]);

        foreach ($data['health'] ?? [] as $health) {
            DB::table('agent_routes')->where('agent_id', $agent->id)->where('id', $health['id'])->update(['health' => json_encode($health)]);
        }
        $job = Fleet::sync($agent, $data);
        if (($job['kind'] ?? null) === 'update') {
            $release = Instance::get('agent_release');
            if (($release['version'] ?? null) === $job['target']) {
                $job += array_intersect_key($release, array_flip(['bundle', 'attestation']));
            }
        }

        return ['job' => $job, 'agent' => $agent->id, 'routes' => DB::table('agent_routes')->where('agent_id', $agent->id)->get(['id', 'source', 'enabled', 'generation', 'probe'])];
    }
}
