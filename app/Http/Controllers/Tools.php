<?php

namespace App\Http\Controllers;

use App\Instance;
use App\Security;
use Illuminate\Http\Request;

class Tools
{
    public function index()
    {
        abort_unless(auth()->user()->admin, 403);
        $smtp = Instance::get('smtp');
        unset($smtp['password']);
        $updates = Instance::get('updates');
        $license = Instance::license(Instance::get('license')['token'] ?? '');

        return view('account.tools', compact('smtp', 'updates', 'license'));
    }

    public function save(Request $request)
    {
        abort_unless(auth()->user()->admin, 403);
        $action = $request->validate(['action' => 'required|in:check,smtp,reset,test,license'])['action'];
        switch ($action) {
            case 'check':
                if (! Instance::check()) {
                    return back()->withErrors(['updates' => __('Check failed. Verify GitHub access.')]);
                }
                break;
            case 'smtp':
                $data = $request->validate(['host' => ['required', 'max:253', 'regex:/^[a-zA-Z0-9.-]+$/D'], 'scheme' => 'required|in:smtp,smtps', 'port' => 'required|integer|between:1,65535', 'from' => 'required|email', 'username' => 'nullable|string|max:254', 'password' => 'nullable|string|max:512']);
                $old = Instance::get('smtp');
                if (($data['password'] ?? null) === null && ($old['host'] ?? null) === $data['host'] && ($old['username'] ?? null) === ($data['username'] ?? null)) {
                    $data['password'] = $old['password'] ?? null;
                }
                Instance::put('smtp', $data);
                break;
            case 'test':
                if (! Instance::get('smtp') || ! rescue(fn () => Instance::raw('Logivelle SMTP test', fn ($m) => $m->to(auth()->user()->email)->subject('Logivelle SMTP')), null, false)) {
                    return back()->withErrors(['smtp' => __('Delivery failed. Check your settings.')]);
                }
                break;
            case 'reset':Instance::put('smtp', []);
                break;
            case 'license':
                $token = $request->validate(['token' => 'nullable|string|max:8192'])['token'] ?? '';
                if ($token !== '' && ! Instance::license($token)) {
                    return back()->withErrors(['token' => __('Invalid or expired license')]);
                }
                Instance::put('license', compact('token'));
                break;
        }
        Security::record('instance.'.$action);

        return back()->with('toast', __('Saved'));
    }
}
