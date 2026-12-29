<?php

namespace App;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class Alerts
{
    public static function projects(User $user)
    {
        return DB::table('projects')->when(! $user->admin, fn ($q) => $q->whereIn('id', \App\Access::members()->where('user_id', $user->id)->select('project_id')));
    }

    public static function paused(int $project, ?int $stream = null): bool
    {
        return DB::table('alert_windows')->where('project_id', $project)
            ->where(fn ($q) => $q->whereNull('stream_id')->orWhere('stream_id', $stream))
            ->where('starts', '<=', now())->where('ends', '>', now())->exists();
    }

    public static function queue(int $project, bool $critical, int $stream = 0, int $total = 1, bool $escalated = false): void
    {
        if (self::paused($project, $stream)) {
            return;
        }
        $minutes = (int) DB::table('projects')->where('id', $project)->value('digest_minutes');
        $subs = DB::table('subscriptions')->where('project_id', $project)
            ->when(! $critical, fn ($q) => $q->where('critical', false))->orderBy('id');
        foreach ($subs->get() as $sub) {
            DB::transaction(function () use ($sub, $stream, $minutes, $total, $escalated) {
                $due = now()->addMinutes($escalated ? 0 : $minutes);
                if (! $escalated && ! $minutes && $sub->sent_at) {
                    $due = $due->max(Carbon::parse($sub->sent_at)->addMinutes(5));
                }
                DB::table('deliveries')->insertOrIgnore(['subscription_id' => $sub->id, 'created_at' => now(), 'due' => $due, 'batches' => '{}']);
                $item = DB::table('deliveries')->where('subscription_id', $sub->id)->lockForUpdate()->first();
                if (! $item) {
                    return;
                }
                $batches = json_decode($item->batches ?? '[{"new":1}]', true);
                $key = $escalated ? 'escalated' : 'new';
                $batches[$stream][$key] = ($batches[$stream][$key] ?? 0) + $total;
                DB::table('deliveries')->where('id', $item->id)->update([
                    'batches' => json_encode($batches), 'due' => $escalated ? now() : ($item->batches === '{}' ? $due : $item->due),
                ]);
            }, 3);
        }
    }

    public static function flush(): void
    {
        $due = DB::table('deliveries')->where(fn ($q) => $q->whereNull('due')->orWhere('due', '<=', now()));
        foreach ($due->orderBy('id')->limit(50)->pluck('id') as $id) {
            $item = DB::transaction(function () use ($id) {
                $row = DB::table('deliveries')->lockForUpdate()->find($id);
                // Persist the in-flight snapshot without holding a lock during network I/O.
                if ($row && ! $row->processing) {
                    $row->processing = $row->batches ?? '[{"new":1}]';
                    DB::table('deliveries')->where('id', $id)->update(['processing' => $row->processing, 'batches' => '{}']);
                }

                return $row;
            });
            if (! $item || ! ($sub = DB::table('subscriptions')->find($item->subscription_id))) {
                continue;
            }
            $count = $urgent = 0;
            foreach (json_decode($item->processing, true) as $stream => $batch) {
                if (self::paused($sub->project_id, $stream)) {
                    continue;
                }
                $urgent += $batch['escalated'] ?? 0;
                $count += array_sum($batch);
            }
            if ($count) {
                self::send($sub, label: $urgent === $count ? 'Unclaimed incident' : ($count > 1 ? 'Incident digest' : 'New error'), total: $count);
            }
            DB::transaction(function () use ($id) {
                $row = DB::table('deliveries')->lockForUpdate()->find($id);
                if (! $row) {
                    return;
                }
                $pending = DB::table('deliveries')->where('id', $id);
                if ($row->batches === '{}') {
                    $pending->delete();
                } else {
                    $pending->update(['processing' => null]);
                }
            });
        }
    }

    public static function escalate(): void
    {
        $due = DB::table('issues')->where('escalate_due', '<=', now());
        foreach ($due->orderBy('escalate_due')->limit(200)->pluck('id') as $id) {
            DB::transaction(function () use ($id) {
                $issue = DB::table('issues')->where('escalate_due', '<=', now())->lockForUpdate()->find($id);
                if (! $issue) {
                    return;
                }
                DB::table('issues')->where('id', $id)->update(['escalate_due' => null]);
                if ($issue->status !== 'open' || $issue->assignee) {
                    return;
                }
                $project = DB::table('projects as p')->join('streams as s', 's.project_id', 'p.id')
                    ->where('s.id', $issue->stream_id)->where('s.deleting', false)->where('p.deleting', false)
                    ->where('p.unclaimed_minutes', '>', 0)->value('p.id');
                if (! $project || self::paused($project, $issue->stream_id)) {
                    return;
                }
                Notices::publish($project, 'Unclaimed incident', $id);
                self::queue($project, true, $issue->stream_id, 1, true);
            }, 3);
        }
    }

    public static function send($sub, bool $test = false, string $label = 'New error', ?string $monitor = null, bool $agent = false, int $total = 1, ?int $monitorId = null, ?string $reportKey = null): bool
    {
        $user = User::find($sub->user_id);
        if (! $user || $user->suspended || ! ($project = self::projects($user)->where('deleting',false)->find($sub->project_id))) {
            return false;
        }
        $record = fn ($result) => DB::table('subscriptions')->where('id', $sub->id)->exists() && DB::table('alert_history')->insertOrIgnore([
            'subscription_id' => $sub->id, 'label' => $label, 'monitor' => $agent ? null : $monitor, 'monitor_id' => $monitorId, 'total' => $total, 'agent' => $agent,
            'report_key'=>$reportKey,'test' => $test, 'result' => $result, 'created_at' => now(),
        ]);
        $clock = now('UTC')->format('H:i');
        $from = $user->quiet_start;
        $to = $user->quiet_end;
        if (! $test && $from && $to && ($from < $to ? ($clock >= $from && $clock < $to) : ($clock >= $from || $clock < $to))) {
            $record('Quiet hours');

            return false;
        }
        $locale = $user->locale ?? 'fr';
        $title = __($label, [], $locale).($total > 1 ? ' ×'.$total : '');
        $link = rtrim(config('app.url'), '/').'/'.$project->id.($agent ? '/agents' : ($monitor !== null ? '/ops/monitors' : ''));
        $body = $project->name.(!$test && $monitor !== null ? ' · '.$monitor : '');
        $text = ($test ? 'Logivelle · Test' : $title.($monitor !== null ? ' · '.$monitor : '')).' · '.$project->name.' · '.$link;
        try {
            if ($reportKey && !str_starts_with($sub->channel,'push:')) {
                $text = Reports::message($user,$sub,$reportKey);
                $lines = explode("\n",$text);
                if (str_starts_with(end($lines), rtrim(config('app.url'), '/').'/reports?')) {
                    $link = array_pop($lines);
                }
                $body = implode("\n",$lines);
            }
            $config = decrypt($sub->settings);
            $http = Http::withoutRedirecting()->connectTimeout(2)->timeout(5);
            $channel = str_starts_with($sub->channel, 'push:') ? 'push' : $sub->channel;
            $success = match ($channel) {
                'push' => app(BrowserPush::class)->deliver($sub, $config, $test ? __('Test notification', [], $locale) : $title, $monitor !== null, agent: $agent, reportKey: $reportKey),
                'email' => (config('mail.default') === 'array' || Instance::mailEnabled()) && Instance::email($user->email, $test ? __('Test notification', [], $locale) : $title, $body, $link, locale: $locale) !== null,
                'telegram' => $http->post('https://api.telegram.org/bot'.$config['password'].'/sendMessage', ['chat_id' => $config['chat'], 'text' => $text, 'disable_web_page_preview' => true])->json('ok') === true,
                'ntfy' => $http->withToken($config['password'])->withBody($text, 'text/plain')->post('https://ntfy.sh/'.$config['topic'])->successful(),
            };
        } catch (\Throwable) {
            $success = false;
        }
        $record($success ? 'Sent' : 'Failed');
        DB::table('subscriptions')->where('id', $sub->id)->update(['result' => $success ? 'Sent' : 'Failed', 'sent_at' => ($reportKey || $test || $monitor !== null) ? $sub->sent_at : now()]);

        return $success;
    }
}
