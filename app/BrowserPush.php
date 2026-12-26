<?php

namespace App;

use GuzzleHttp\Client;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;
use Psr\Http\Client\ClientInterface;
use Psr\Log\NullLogger;

class BrowserPush
{
    // Do not allow arbitrary outbound requests or redirects from user-supplied endpoints.
    private const ENDPOINT = '~\Ahttps://(?:fcm\.googleapis\.com|updates\.push\.services\.mozilla\.com|(?:[a-z0-9-]+\.)?push\.apple\.com|(?:[a-z0-9-]+\.)?notify\.windows\.com)/[a-zA-Z0-9_./:=?%&+-]+\z~D';

    public static function keys(): array
    {
        if (! ($keys = Instance::get('webpush'))) {
            DB::table('instance_options')->insertOrIgnore(['name' => 'webpush', 'value' => encrypt(VAPID::createVapidKeys())]);
            $keys = Instance::get('webpush');
        }

        return $keys;
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'project_id' => 'required|integer',
            'device' => 'required|string|max:48',
            'endpoint' => ['required', 'string', 'max:2048', 'regex:'.self::ENDPOINT],
            'keys' => 'required|array:p256dh,auth',
            'keys.p256dh' => ['required', 'string', 'regex:/\AB[A-Za-z0-9_-]{86}\z/'],
            'keys.auth' => ['required', 'string', 'regex:/\A[A-Za-z0-9_-]{22}\z/'],
            'critical' => 'boolean', 'monitor_alerts' => 'boolean',
        ]);
        abort_unless(Alerts::projects($request->user())->find($data['project_id']), 403);
        $channel = 'push:'.hash('sha256', $data['endpoint']);
        $user = $request->user()->id;
        DB::transaction(function () use ($user, $data, $channel) {
            DB::table('users')->where('id', $user)->lockForUpdate()->first();
            $pair = ['user_id' => $user, 'project_id' => $data['project_id']];
            $existing = DB::table('subscriptions')->where($pair)->where('channel', 'like', 'push:%')->pluck('channel');
            abort_if(! $existing->contains($channel) && $existing->count() >= 10, 409);
            // A browser subscription belongs to a single account, including on shared devices.
            DB::table('subscriptions')->where('channel', $channel)->where('user_id', '!=', $user)->delete();
            DB::table('subscriptions')->updateOrInsert($pair + ['channel' => $channel], [
                'settings' => encrypt(['device' => $data['device'], 'endpoint' => $data['endpoint'], 'keys' => $data['keys']]),
                'critical' => $data['critical'] ?? false, 'monitor_alerts' => $data['monitor_alerts'] ?? false, 'result' => null,
            ]);
        });


        return response()->json(['saved' => true]);
    }

    public function deliver($sub, array $settings, string $body, bool $monitor, ?ClientInterface $client = null, bool $agent = false, ?string $reportKey = null): bool
    {
        if (! preg_match(self::ENDPOINT, $settings['endpoint'])) {
            return false;
        }
        $web = new WebPush(['VAPID' => self::keys() + ['subject' => config('app.url')]], ['TTL' => 300],
            $client ?? new Client(['allow_redirects' => false, 'connect_timeout' => 2, 'timeout' => 5]), logger: new NullLogger);
        $payload = json_encode(['body' => $body, 'project' => (int) $sub->project_id, 'monitor' => $monitor] + ($reportKey ? ['report'=>$reportKey] : []) + ($agent ? ['agent'=>true] : []), JSON_THROW_ON_ERROR);
        $report = $web->sendOneNotification(Subscription::create($settings + ['contentEncoding' => 'aes128gcm']), $payload);
        if ($report->isSubscriptionExpired()) {
            DB::table('subscriptions')->where('channel', $sub->channel)->where('user_id', $sub->user_id)->delete();
        }

        return $report->isSuccess();
    }
}
