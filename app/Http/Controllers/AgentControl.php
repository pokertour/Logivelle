<?php

namespace App\Http\Controllers;

use App\Alerts;
use App\Fleet;
use App\Instance;
use App\Security;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AgentControl
{
    private function role(int $project): string
    {
        abort_unless(Alerts::projects(auth()->user())->find($project), 403);

        return auth()->user()->admin ? 'admin' : \App\Access::members()->where('project_id', $project)->where('user_id', auth()->id())->value('role') ?? abort(403);
    }

    private function scoped(int $project)
    {
        return DB::table('agent_routes as r')->join('streams as s', 'r.stream_id', 's.id')->where('s.project_id', $project);
    }

    public function index(int $project)
    {
        $role = $this->role($project);
        $streams = DB::table('streams')->where('project_id', $project)->where('deleting', false)->pluck('name', 'id');
        $rules = $this->scoped($project)->select('r.*')->get()->groupBy('agent_id');
        $agents = DB::table('agents')->whereIn('id', $rules->keys())->get(['id', 'name', 'version', 'seen', 'dedicated_to']);
        $latest = Instance::get('agent_release')['version'] ?? null;

        return view('project-agents', compact('project', 'agents', 'rules', 'streams', 'role', 'latest'));
    }

    public function control(Request $request, int $project)
    {
        $role = $this->role($project);
        $action = $request->validate(['action' => 'required|in:diagnose,reload,pause,resume,move,restart'])['action'];
        abort_unless($role === 'admin' || ($role === 'developer' && in_array($action, ['diagnose', 'reload'])), 403);
        abort_if(in_array($action,['move','pause','resume'],true) && !auth()->user()->admin,403);
        DB::transaction(function () use ($request, $action, $project) {
            $agent = DB::table('agents')->lockForUpdate()->find($request->integer('agent')) ?? abort(404);
            $rules = $this->scoped($project)->where('r.agent_id', $agent->id);
            if ($action === 'restart') {
                abort_unless($rules->exists() && Fleet::dedicated($agent, $project), 403);
                abort_if(Fleet::pending($agent->id)->exists() || version_compare($agent->version ?? '0', '0.3.0', '<'), 409);
                DB::table('agent_jobs')->insert(['agent_id' => $agent->id, 'project_id' => $project, 'kind' => 'restart', 'created_at' => now(), 'updated_at' => now()]);
            } else {
                $rule = $rules->where('r.id', $request->integer('route'))->first(['r.*']) ?? abort(403);
                $target = DB::table('agent_routes')->where('id', $rule->id)->where('stream_id', $rule->stream_id);
                if ($action === 'move') {
                    $stream = DB::table('streams')->where('project_id', $project)->where('deleting', false)->find($request->integer('stream')) ?? abort(403);
                    $target->update(['stream_id' => $stream->id]);
                } elseif ($action === 'diagnose' || $action === 'reload') {
                    $target->increment($action === 'diagnose' ? 'probe' : 'generation');
                } else {
                    $target->update(['enabled' => $action === 'resume']);
                }
            }
            Security::record('collector.'.$action, 'project:'.$project.'/agent:'.$agent->id.'/route:'.$request->integer('route'));
        });

        return back()->with('toast', __('Saved'));
    }

    public function deploy(Request $request)
    {
        abort_unless(auth()->user()->admin, 403);
        $action = $request->validate(['action' => 'required|in:check,configure,deploy,cancel'])['action'];
        if ($action === 'check') {
            if (! Fleet::check()) {
                return back()->withErrors(['updates' => __('Check failed. Verify GitHub access.')]);
            }

            return back()->with('toast', __('Saved'));
        }
        $ids = $request->validate(['ids' => 'required|array|min:1|max:200', 'ids.*' => 'integer|distinct|exists:agents,id'])['ids'];
        $settings = [];
        $release = Instance::get('agent_release');
        if ($action === 'configure') {
            $settings = $request->validate(['policy' => 'required|in:manual,automatic,scheduled', 'weekday' => 'required|integer|between:1,7', 'hour' => 'required|integer|between:0,23', 'dedicated_to' => 'nullable|integer|exists:projects,id']);
            $settings['dedicated_to'] = $settings['dedicated_to'] ?? null;
        }
        $count = DB::transaction(function () use ($ids, $release, $action, $settings) {
            $count = 0;
            foreach (DB::table('agents')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get() as $agent) {
                if ($action === 'configure') {
                    if (Fleet::pending($agent->id)->where('kind','restart')->exists()) {
                        throw ValidationException::withMessages(['dedicated_to'=>__('Restart pending')]);
                    }
                    if ($settings['dedicated_to']) {
                        $agent->dedicated_to = (int) $settings['dedicated_to'];
                        if (! Fleet::dedicated($agent, $agent->dedicated_to)) {
                            throw ValidationException::withMessages(['dedicated_to' => __('This agent has routes in another application.')]);
                        }
                    }
                    DB::table('agents')->where('id', $agent->id)->update($settings);
                } elseif ($action === 'cancel') {
                    $job = Fleet::pending($agent->id)->where('state', 'queued')->first();
                    if (! $job) {
                        continue;
                    }
                    Fleet::finish($job, 'cancelled');
                } elseif (! Fleet::queue($agent, $release, true)) {
                    continue;
                }
                $count++;
                Security::record('fleet.'.$action, 'agent:'.$agent->id);
            }

            return $count;
        });

        return back()->with('toast',$action === 'deploy' ? __('Updates queued: :count',['count' => $count]) : __('Saved'));
    }
}
