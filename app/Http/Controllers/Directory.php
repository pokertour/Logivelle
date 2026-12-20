<?php

namespace App\Http\Controllers;

use App\Archive;
use App\Security;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class Directory
{
    public function users(int $id)
    {
        abort_unless(auth()->user()->admin, 403);
        $person = DB::table('users')->find($id, ['id', 'name', 'email', 'admin', 'suspended', 'two_factor_confirmed_at']) ?? abort(404);
        $roles = DB::table('members')->where('user_id', $id)->pluck('role', 'project_id');
        $projects = DB::table('projects')->orderBy('name')->pluck('name', 'id');
        $last = DB::table('security_events')->where('actor', $id)->where('action', 'login.success')->max('created_at');

        return view('account.user', compact('person', 'roles', 'projects', 'last'));
    }

    public function change(Request $request, int $id)
    {
        abort_unless(auth()->user()->admin && auth()->id() !== $id, 403);
        $action = $request->validate(['action' => 'required|in:promote,demote,suspend,restore,disconnect,rename,access,delete'])['action'];
        DB::transaction(function () use ($id, $action, $request) {
            // Lock both accounts in a stable order and recheck privileges after concurrent changes.
            $users = DB::table('users')->whereIn('id', [auth()->id(), $id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $actor = $users->get(auth()->id());
            abort_unless($actor?->admin && ! $actor->suspended, 403);
            $user = $users->get($id) ?? abort(404);
            $target = 'user:'.$id;
            if ($action === 'delete') {
                abort_unless($request->input('confirmation') === $user->email, 422);
                Security::revokeOthers($id);
                DB::table('invitations')->where('email', $user->email)->delete();
                DB::table('password_reset_tokens')->where('email', $user->email)->delete();
                DB::table('users')->where('id', $id)->delete();
            } elseif ($action === 'access') {
                abort_if($user->admin, 403);
                $data = $request->validate(['project_id' => 'required|integer|exists:projects,id', 'role' => 'required|in:none,reader,developer,admin']);
                $project = $data['project_id'];
                $pair = ['user_id' => $id, 'project_id' => $project];
                if ($data['role'] === 'none') {
                    DB::table('members')->where($pair)->delete();
                    DB::table('subscriptions')->where($pair)->delete();
                    DB::table('read_tokens')->where($pair)->delete();
                    DB::table('issues')->whereIn('stream_id', DB::table('streams')->where('project_id', $project)->select('id'))->where('assignee', $id)->update(['assignee' => null]);
                } else {
                    DB::table('members')->updateOrInsert($pair, ['role' => $data['role']]);
                }
                $target .= '/project:'.$project.'/'.$data['role'];
            } elseif ($action === 'rename') {
                DB::table('users')->where('id', $id)->update($request->validate(['name' => 'required|string|max:80']));
            } else {
                $changes = match ($action) {
                    'promote','demote' => ['admin' => $action === 'promote'],
                    'suspend','restore' => ['suspended' => $action === 'suspend'],
                    default => [],
                };
                DB::table('users')->where('id', $id)->update($changes + ['remember_token' => null, 'session_version' => DB::raw('session_version + 1')]);
                Security::revokeOthers($id);
            }
            Security::record('user.'.$action, $target);
        });

        return ($action === 'delete' ? redirect('/admin') : back())->with('toast', __('Saved'));
    }

    public function applications()
    {
        abort_unless(auth()->user()->admin, 403);
        $apps = DB::table('projects')->orderBy('name')->select(['id', 'name', 'paused', 'deleting', 'days', 'quota'])
            ->selectSub(DB::table('streams')->whereColumn('project_id', 'projects.id')->selectRaw('count(*)'), 'streams')
            ->selectSub(DB::table('members')->whereColumn('project_id', 'projects.id')->selectRaw('count(*)'), 'members')->get();

        return view('account.applications', compact('apps'));
    }

    public function destroy(Request $request, int $id)
    {
        abort_unless(auth()->user()->admin, 403);
        DB::transaction(function () use ($id, $request) {
            $project = DB::table('projects')->where('deleting', false)->lockForUpdate()->find($id) ?? abort(404);
            abort_unless($request->input('confirmation') === $project->name, 422);
            DB::table('projects')->where('id', $id)->update(['paused' => true, 'deleting' => true]);
            Archive::retireStreams($id);
            Security::record('application.deletion_requested', 'project:'.$id);
        });

        Archive::collect($id);
        $pending = DB::table('projects')->where('id', $id)->exists();

        return redirect('/admin/applications')->with('toast', $pending ? __('Archive cleanup pending') : __('Application deleted'));
    }

    public function update(Request $request, int $id)
    {
        abort_unless(auth()->user()->admin, 403);
        abort_unless(DB::table('projects')->where('id', $id)->exists(), 404);
        $action = $request->validate(['action' => 'required|in:pause,resume,rename'])['action'];
        $changes = $action === 'rename' ? $request->validate(['name' => ['required', 'string', 'max:80', Rule::unique('projects')->ignore($id)]]) : ['paused' => $action === 'pause'];
        DB::table('projects')->where('id', $id)->where('deleting', false)->update($changes);
        Security::record('application.'.$action, 'project:'.$id);

        return back()->with('toast', __('Saved'));
    }
}
