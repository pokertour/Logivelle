<?php

namespace App;

use Illuminate\Support\Facades\DB;

final class Security
{
    public static function policy(): object
    {
        return DB::table('security_policy')->find(1);
    }

    public static function passwordRules(): string
    {
        return 'required|string|min:'.self::policy()->password_min.'|max:72';
    }

    public static function record(string $action, ?string $target = null, ?int $actor = null): void
    {
        DB::table('security_events')->insert([
            'actor' => $actor ?? auth()->id(),
            'action' => $action,
            'target' => $target,
            'ip' => request()->ip(),
            'created_at' => now(),
        ]);
    }

    public static function revokeOthers(int $user): void
    {
        $tokens = DB::table('oauth_access_tokens')->where('user_id', $user);
        DB::table('oauth_refresh_tokens')->whereIn('access_token_id', (clone $tokens)->select('id'))->update(['revoked' => true]);
        $tokens->update(['revoked' => true]);
        DB::table('oauth_auth_codes')->where('user_id', $user)->update(['revoked' => true]);
        // Revoke persistent logins even when sessions are not stored in SQL.
        DB::table('users')->where('id', $user)->update(['remember_token' => null]);
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table'))
                ->where('user_id', $user)->where('id', '!=', session()->getId())->delete();
        }
    }
}
