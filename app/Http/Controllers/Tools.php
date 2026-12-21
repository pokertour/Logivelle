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

        return view('account.tools', compact('smtp', 'updates'));
    }

    public function save(Request $request)
    {
        abort_unless(auth()->user()->admin, 403);
        $action = $request->validate(['action' => 'required|in:geo,check,smtp,reset,test'])['action'];
        switch ($action) {
            case 'geo':
                $current = Instance::get('geo');
                $request->validate(['account'=>'nullable|digits_between:1,20','license'=>'nullable|string|max:200']);
                $license = $request->input('license') ?: (($current['account']??null)===$request->input('account') ? ($current['license'] ?? '') : '');
                if ($request->boolean('auto') && (!$license || !$request->filled('account'))) {
                    return back()->withErrors(['geo'=>__('MaxMind credentials required')]);
                }
                Instance::put('geo',['enabled'=>$request->boolean('enabled'),'auto'=>$request->boolean('auto'),'account'=>$request->input('account'),'license'=>$license]);
                if ($request->boolean('auto') && $request->boolean('enabled')) {
                    Instance::put('geo_pending',['requested'=>true]);
                }
                break;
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
        }
        Security::record('instance.'.$action);

        return back()->with('toast', __('Saved'));
    }
}
