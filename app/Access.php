<?php

namespace App;

use Illuminate\Support\Facades\DB;

final class Access
{
    public static function members()
    {
        $grants = DB::table('members')->select('project_id', 'user_id', 'role')
            ->unionAll(DB::table('access_group_users as gu')
                ->join('access_group_projects as gp', 'gp.group_id', 'gu.group_id')
                ->select('gp.project_id', 'gu.user_id', 'gp.role'));
        $effective = DB::query()->fromSub($grants, 'grants_by_user')
            ->groupBy('project_id', 'user_id')->select('project_id', 'user_id')
            ->selectRaw("CASE MAX(CASE role WHEN 'admin' THEN 3 WHEN 'developer' THEN 2 ELSE 1 END) WHEN 3 THEN 'admin' WHEN 2 THEN 'developer' ELSE 'reader' END AS role");

        return DB::query()->fromSub($effective, 'members');
    }

    public static function clean(int $project, array $users): void
    {
        foreach (array_chunk($users, 400) as $ids) {
            $remaining = self::members()->where('project_id', $project)->whereIn('user_id', $ids)->pluck('user_id')->all();
            $lost = array_diff($ids, $remaining, DB::table('users')->whereIn('id', $ids)->where('admin', true)->pluck('id')->all());
            if (! $lost) {
                continue;
            }
            foreach (['subscriptions', 'read_tokens'] as $table) {
                DB::table($table)->where('project_id', $project)->whereIn('user_id', $lost)->delete();
            }
            DB::table('issues')->whereIn('stream_id', DB::table('streams')->where('project_id', $project)->select('id'))
                ->whereIn('assignee', $lost)->update(['assignee' => null]);
        }
    }
}
