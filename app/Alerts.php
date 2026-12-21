<?php

namespace App;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

class Alerts
{
    public static function projects(User $user)
    {
        return DB::table('projects')->when(! $user->admin, fn ($q) => $q->whereIn('id', DB::table('members')->where('user_id', $user->id)->select('project_id')));
    }

    public static function queue(int $project, bool $critical)
    {
        $subs = DB::table('subscriptions')->where('project_id', $project)->when(! $critical, fn ($q) => $q->where('critical', false))
            ->where(fn ($q) => $q->whereNull('sent_at')->orWhere('sent_at', '<=', now()->subMinutes(5)));
        foreach ($subs->pluck('id') as $id) {
            DB::table('deliveries')->insertOrIgnore(['subscription_id' => $id, 'created_at' => now()]);
        }
    }

    public static function flush()
    {
        foreach (DB::table('deliveries')->orderBy('id')->limit(50)->get() as $item) {
            $sub = DB::table('subscriptions')->find($item->subscription_id);
            if ($sub) {
                self::send($sub);
            }
            DB::table('deliveries')->where('id', $item->id)->delete();
        }
    }

    public static function send($sub, bool $test = false, string $label = 'New error', ?string $monitor = null, bool $agent = false): bool
    {
        $user = User::find($sub->user_id);
        if (! $user || ! ($project = self::projects($user)->find($sub->project_id))) {
            return false;
        }
        $locale = $user->locale ?? 'fr';
        $text = ($test ? 'Logivelle · Test' : __($label, [], $locale).($monitor !== null ? ' · '.$monitor : '')).' · '.$project->name.' · '.rtrim(config('app.url'), '/').'/'.$project->id.($agent ? '/agents' : ($monitor !== null ? '/ops/monitors' : ''));
        try {
            $config = decrypt($sub->settings);
            $http = Http::withoutRedirecting()->connectTimeout(2)->timeout(5);
            $channel = str_starts_with($sub->channel, 'push:') ? 'push' : $sub->channel;
            $success = match ($channel) {
                'push' => app(BrowserPush::class)->deliver($sub, $config, $test ? __('Test notification', [], $locale) : __($label, [], $locale), $monitor !== null, agent: $agent),
                'email' => (config('mail.default') === 'array' || Instance::mailEnabled()) && \App\Instance::raw($text, fn ($m) => $m->to($user->email)->subject('Logivelle')) !== null,
                'telegram' => $http->post('https://api.telegram.org/bot'.$config['password'].'/sendMessage', ['chat_id' => $config['chat'], 'text' => $text, 'disable_web_page_preview' => true])->json('ok') === true,
                'ntfy' => $http->withToken($config['password'])->withBody($text, 'text/plain')->post('https://ntfy.sh/'.$config['topic'])->successful(),
            };
        } catch (\Throwable) {
            $success = false;
        }
        DB::table('subscriptions')->where('id', $sub->id)->update(['result' => $success ? 'Sent' : 'Failed', 'sent_at' => ($test || $monitor !== null) ? $sub->sent_at : now()]);

        return $success;
    }
}
