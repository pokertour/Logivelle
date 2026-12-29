<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Security;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class Administration
{
    public function index()
    {
        abort_unless(auth()->user()->admin, 403);

        return view('account.admin', [
            'users' => DB::table('users')->orderBy('email')->select(['id', 'name', 'email', 'admin', 'suspended', 'two_factor_confirmed_at'])->get(),
            'projects' => DB::table('projects')->orderBy('name')->pluck('name', 'id'),
            'destinations' => DB::table('invitation_projects')->get()->groupBy('invitation_id'),
            'pending' => DB::table('invitations')->orderByDesc('id')->get(['id', 'email', 'expires_at', 'project_id', 'role']),
        ]);
    }

    public function invite(Request $request)
    {
        abort_unless($request->user()->admin, 403);
        $request->merge(['email' => strtolower(trim($request->string('email')))]);
        $email = $request->validate(['email' => 'required|email|max:254|unique:users,email'])['email'];
        $request->validate(['project_ids'=>'sometimes|array','project_ids.*'=>'required|integer|distinct|exists:projects,id','project_id' => 'prohibits:project_ids|nullable|integer|exists:projects,id', 'role' => 'nullable|in:reader,developer,admin']);
        $token = bin2hex(random_bytes(32));
        $digest = hash('sha256', $token);
        DB::transaction(function () use ($request,$digest,$email) {
            DB::table('invitations')->upsert([
                'project_id' => $request->input('project_id'), 'role' => $request->input('role') ?: 'reader', 'email' => $email, 'digest' => $digest, 'expires_at' => now()->addHours(48),
            ], ['email']);
            $id = DB::table('invitations')->where('digest',$digest)->value('id');
            DB::table('invitation_projects')->where('invitation_id',$id)->delete();
            foreach ($request->input('project_ids',[]) as $project) {
                DB::table('invitation_projects')->insert(['invitation_id'=>$id,'project_id'=>$project]);
            }
        });
        Security::record('invitation.created');
        $link = rtrim(config('app.url'), '/').'/invite/'.$token;
        if (! \App\Instance::mailEnabled()) {
            return back()->with('invitation', encrypt($link))->with('toast', __('Invitation created'));
        }

        try {
            \App\Instance::email($email, __('Logivelle invitation'), __('Choose your Logivelle password within 48 hours.'), $link, __('Choose my password'));
        } catch (\Throwable) {
            DB::table('invitations')->where('digest', $digest)->delete();

            return back()->withErrors(['email' => __('Delivery failed. Check your settings.')]);
        }

        return back()->with('toast', __('Invitation sent'));
    }

    public function revoke(int $id)
    {
        abort_unless(auth()->user()->admin, 403);
        DB::table('invitations')->where('id', $id)->delete();
        Security::record('invitation.revoked', 'invite:'.$id);

        return back()->with('toast', __('Invitation revoked'));
    }

    private function pending(string $token)
    {
        return DB::table('invitations')->where('digest', hash('sha256', $token))->where('expires_at', '>', now());
    }

    public function show(string $token)
    {
        $invitation = $this->pending($token)->first() ?? abort(410);

        return response()->view('account.invite', compact('invitation', 'token'))
            ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function accept(Request $request, string $token)
    {
        $data = $request->validate(['name' => 'required|string|max:80', 'password' => Security::passwordRules().'|confirmed']);
        DB::transaction(function () use ($token, $data) {
            $invitation = $this->pending($token)->lockForUpdate()->first() ?? abort(410);
            abort_if(User::withoutGlobalScope('active')->whereEmail($invitation->email)->exists(), 410);
            $user = User::create($data + ['email' => $invitation->email]);
            $projects = DB::table('invitation_projects')->where('invitation_id',$invitation->id)->pluck('project_id');
            foreach ($projects->push($invitation->project_id)->filter()->unique() as $project) {
                DB::table('members')->insert(['project_id' => $project, 'role' => $invitation->role, 'user_id' => $user->id]);
            }
            abort_unless($this->pending($token)->delete() === 1, 410);
            Security::record('invitation.accepted', null, $user->id);
        });

        return redirect('/login')->with('toast', __('Account created'));
    }
}
