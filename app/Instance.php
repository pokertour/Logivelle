<?php

namespace App;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

class Instance
{
    public static function get(string $name): array
    {
        $value = DB::table('instance_options')->where('name', $name)->value('value');

        return $value ? decrypt($value) : [];
    }

    public static function put(string $name, array $data): void
    {
        DB::table('instance_options')->updateOrInsert(['name' => $name], ['value' => encrypt($data)]);
    }

    public static function check(): bool
    {
        $client = Http::acceptJson()->withoutRedirecting()->timeout(6)->connectTimeout(3);
        if ($token = config('instance.github')) {
            $client = $client->withToken($token);
        }
        $tag = rescue(fn () => $client->get('https://api.github.com/repos/pokertour/Logivelle/releases/latest')->throw()->json('tag_name'), null, false);
        $ok = is_string($tag) && preg_match('/^v\d+\.\d+\.\d+$/D', $tag);
        self::put('updates', ['checked' => now()->toDateTimeString(), 'ok' => (bool) $ok, 'tag' => $ok ? $tag : (self::get('updates')['tag'] ?? null)]);

        return (bool) $ok;
    }

    public static function mailEnabled(): bool
    {
        return self::get('smtp') !== [] || ! in_array(config('mail.default'), ['array', 'log']);
    }

    public static function transport(array $smtp): array
    {
        $plain = ($smtp['scheme'] ?? null) === 'plain';
        if ($plain) {
            $smtp['scheme'] = 'smtp';
        }

        return ['transport' => 'smtp', 'timeout' => 8, 'auto_tls' => ! $plain, 'require_tls' => ! $plain] + $smtp;
    }

    public static function email(string $to, string $heading, string $body, ?string $link = null, ?string $action = null, ?string $locale = null)
    {
        $smtp = self::get('smtp');
        $mailer = $smtp ? Mail::build(self::transport($smtp)) : Mail::mailer();
        if ($smtp) {
            $mailer->alwaysFrom($smtp['from'], 'Logivelle');
        }
        $locale ??= app()->getLocale();
        $action ??= __('Open Logivelle', [], $locale);
        $plain = $heading."\n\n".$body.($link ? "\n\n".$action."\n".$link : '');

        return $mailer->send(['html'=>'emails.notice','raw'=>$plain],
            compact('heading','body','link','action','locale'),
            fn ($message) => $message->to($to)->subject('Logivelle · '.$heading));
    }
}
