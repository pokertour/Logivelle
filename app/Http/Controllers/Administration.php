<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class Administration
{
    public function index()
    {
        abort_unless(auth()->user()->admin, 403);

        return response()->view('account.admin', [
            'users' => User::orderBy('email')->get(['name', 'email', 'admin']),
            'pending' => DB::table('invitations')->orderByDesc('id')->get(['id', 'email', 'expires_at']),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function invite(Request $request)
    {
        abort_unless($request->user()->admin, 403);
        $request->merge(['email' => strtolower(trim($request->string('email')))]);
        $email = $request->validate(['email' => 'required|email|max:254|unique:users,email'])['email'];
        $token = bin2hex(random_bytes(32));
        $digest = hash('sha256', $token);
        DB::table('invitations')->upsert([
            'email' => $email, 'digest' => $digest, 'expires_at' => now()->addHours(48),
        ], ['email']);

        \App\Security::record('invitation.created');
        $link = rtrim(config('app.url'), '/').'/invite/'.$token;
        if (in_array(config('mail.default'), ['log', 'array'])) {
            return back()->with('invitation', encrypt($link))->with('toast', __('Invitation created'));
        }

        try {
            Mail::raw(__('Choose your Logivelle password within 48 hours.')."\n".$link,
                fn ($message) => $message->to($email)->subject(__('Logivelle invitation')));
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
        \App\Security::record('invitation.revoked', 'invite:'.$id);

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
        $data = $request->validate(['name' => 'required|string|max:80', 'password' => \App\Security::passwordRules().'|confirmed']);
        DB::transaction(function () use ($token, $data) {
            $invitation = $this->pending($token)->lockForUpdate()->first() ?? abort(410);
            abort_unless($this->pending($token)->delete() === 1, 410);
            abort_if(User::whereEmail($invitation->email)->exists(), 410);
            $user = User::create($data + ['email' => $invitation->email]);
            \App\Security::record('invitation.accepted', null, $user->id);
        });

        return redirect('/login')->with('toast', __('Account created'));
    }
}
