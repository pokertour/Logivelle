<?php

namespace App;

use Illuminate\Support\Facades\DB;

class Notices
{
    public static function publish(int $project, string $kind, ?int $issue = null, ?int $recipient = null, ?string $monitor = null): void
    {
        $users = DB::table('users')->where('suspended', false)->where(fn ($q) => $q->where('admin', true)->orWhereIn('id', \App\Access::members()->where('project_id', $project)->select('user_id')))
            ->when($recipient, fn ($q) => $q->where('id', $recipient))
            ->selectRaw('id, ?, ?, ?, ?, ?', [$project, $kind, $issue, $monitor, now()]);
        DB::table('notices')->insertUsing(['user_id', 'project_id', 'kind', 'issue_id', 'monitor', 'created_at'], $users);
    }

    public static function mine()
    {
        return DB::table('notices')->where('user_id', auth()->id())->whereIn('project_id', Alerts::projects(auth()->user())->select('id'));
    }
}
