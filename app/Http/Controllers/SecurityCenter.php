<?php

namespace App\Http\Controllers;

use App\Security;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SecurityCenter
{
    private function sessions()
    {
        return DB::connection(config('session.connection'))->table(config('session.table'))
            ->whereNotNull('user_id')->where('id', '!=', session()->getId())
            ->where('last_activity', '>', now()->subMinutes(min(config('session.lifetime'), Security::policy()->idle_minutes))->timestamp);
    }

    public function index()
    {
        abort_unless(auth()->user()->admin, 403);
        $policy = Security::policy();
        $sessions = config('session.driver') === 'database'
            ? $this->sessions()->latest('last_activity')->limit(100)->get(['user_id', 'ip_address', 'last_activity', 'id'])
            : collect();
        $events = DB::table('security_events')->latest('id')->limit(100)->get();
        $users = DB::table('users')->whereIn('id', $events->pluck('actor')->merge($sessions->pluck('user_id')))->pluck('email', 'id');

        return view('account.center', compact('policy', 'sessions', 'events', 'users'));
    }

    public function save(Request $request)
    {
        abort_unless($request->user()->admin, 403);
        $data = $request->validate([
            'password_min' => 'required|integer|between:12,64',
            'idle_minutes' => 'required|integer|min:5|max:'.config('session.lifetime'),
            'key_days' => 'required|integer|between:0,3650',
            'mask_fields' => ['nullable', 'string', 'max:500', 'regex:/^[a-zA-Z0-9_,. -]+$/D'],
            'admin_mfa' => 'sometimes|boolean',
        ]);
        $data['admin_mfa'] = $request->boolean('admin_mfa');
        $data['mask_fields'] = strtolower($data['mask_fields'] ?? '');
        DB::table('security_policy')->where('id', 1)->update($data);
        Security::record('policy.updated', $data['admin_mfa'] ? 'admin_mfa:on' : 'admin_mfa:off');

        return redirect('/admin/security')->with('toast', __('Saved'));
    }

    public function revoke(string $reference)
    {
        abort_unless(auth()->user()->admin && config('session.driver') === 'database', 403);
        $row = $this->sessions()->get(['id', 'user_id'])->first(fn ($s) => hash_equals(hash('sha256', $s->id), $reference));
        abort_unless($row, 404);
        $this->sessions()->where('id', $row->id)->delete();
        // Laravel uses one persistent login token per account.
        DB::table('users')->where('id', $row->user_id)->update(['remember_token' => null]);
        Security::record('session.revoked', 'user:'.$row->user_id);

        return back()->with('toast', __('Session revoked'));
    }
}
