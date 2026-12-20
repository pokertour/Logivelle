<?php

namespace App\Http\Controllers;

use App\Alerts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class Preferences
{
    public function security(Request $request)
    {
        $providers = DB::table('providers')->get(['id', 'driver', 'client', 'issuer', 'enabled'])->keyBy('driver');
        $linked = DB::table('identities')->where('user_id', auth()->id())->pluck('provider_id');

        return response()->view('account.security', compact('providers', 'linked'))->header('Cache-Control', 'private, no-store');
    }

    private function own()
    {
        return DB::table('subscriptions')->where('user_id', auth()->id());
    }

    public function notifications()
    {
        $projects = Alerts::projects(auth()->user())->get()->keyBy('id');
        $subscriptions = $this->own()->whereIn('project_id', $projects->keys())->get(['id', 'project_id', 'channel', 'critical', 'monitor_alerts', 'result', 'sent_at', 'settings']);
        foreach ($subscriptions as $subscription) {
            if (str_starts_with($subscription->channel, 'push:')) {
                $subscription->channel = 'Push · '.decrypt($subscription->settings)['device'];
            }
            unset($subscription->settings);
        }

        return view('account.notifications', compact('projects', 'subscriptions'));
    }

    public function subscribe(Request $request)
    {
        $request->validate(['project_id' => 'required|integer', 'channel' => ['required', Rule::in(['email', 'telegram', 'ntfy'])]]);
        abort_unless(Alerts::projects($request->user())->find($request->project_id), 403);
        $settings = match ($request->channel) {
            'email' => [],
            'telegram' => $request->validate(['password' => ['required', 'regex:/^\d+:[a-zA-Z0-9_-]{20,100}$/D'], 'chat' => ['required', 'regex:/^-?\d{1,20}$/D']]),
            'ntfy' => $request->validate(['password' => ['required', 'regex:/^[a-zA-Z0-9_-]{8,200}$/D'], 'topic' => ['required', 'regex:/^[a-zA-Z0-9_-]{1,64}$/D']]),
        };
        DB::table('subscriptions')->updateOrInsert(['user_id' => auth()->id(), 'project_id' => $request->project_id, 'channel' => $request->channel], ['monitor_alerts' => $request->boolean('monitor_alerts'), 'critical' => $request->boolean('critical'), 'settings' => encrypt($settings), 'sent_at' => null, 'result' => null]);

        return back()->with('saved', true);
    }

    public function widgets($widgets): void
    {
        validator(['widgets' => $widgets], ['widgets' => 'required|array|min:1|max:5', 'widgets.*' => 'in:events,incidents,active,errors,chart'])->validate();
        DB::table('users')->where('id', auth()->id())->update(['dashboard' => json_encode(array_values(array_unique($widgets)))]);
        auth()->user()->refresh();
    }

    public function monitors(Request $request, int $id)
    {
        $this->setMonitors($id, $request->boolean('monitor_alerts'));

        return back()->with('saved', true);
    }

    public function setMonitors(int $id, bool $enabled): void
    {
        $subscription = $this->own()->find($id) ?? abort(404);
        abort_unless(Alerts::projects(auth()->user())->find($subscription->project_id), 403);
        $this->own()->where('id', $id)->update(['monitor_alerts' => $enabled]);
    }

    public function deleteSubscription(int $id): void
    {
        $this->own()->where('id', $id)->delete();
    }

    public function remove(int $id)
    {
        $this->deleteSubscription($id);

        return back()->with('saved', true);
    }

    public function test(int $id)
    {
        $sub = $this->own()->find($id) ?? abort(404);

        return Alerts::send($sub, true) ? back()->with('saved', true) : back()->withErrors(['channel' => __('Delivery failed. Check your settings.')]);
    }
}
