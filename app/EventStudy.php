<?php

namespace App;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class EventStudy
{
    public static function inspect(User $user, int $project, int $id, ?int $compare, string $pins): ?array
    {
        if (! Intelligence::allowed($user, false)->find($project)) {
            return null;
        }
        $query = Operations::events($project)->where('s.deleting', false);
        $ids = collect(explode(',', substr($pins, 0, 240)))->filter(fn ($v) => ctype_digit($v))->take(10);
        $rows = (clone $query)->whereIn('e.id', [$id, $compare, ...$ids])->get([
            'e.id', 'e.issue_id', 'i.stream_id', 's.name as stream', 'e.received', 'e.level',
            'e.environment', 'e.release_name', 'e.message', 'e.http_status', 'e.request_id', 'e.facets',
        ])->keyBy('id');
        if (! ($seed = $rows->get($id))) {
            return null;
        }
        $folder = $rows->only($ids->all())->sortBy('received');
        $diff = [];
        if ($other = $rows->get($compare)) {
            $fields = fn ($row) => array_diff_key((array) $row, array_flip(['facets', 'stream_id', 'id'])) + (json_decode($row->facets ?? '{}', true) ?: []);
            $a = $fields($seed);
            $b = $fields($other);
            foreach (array_unique([...array_keys($a), ...array_keys($b)]) as $key) {
                if (($a[$key] ?? null) !== ($b[$key] ?? null)) {
                    $diff[$key] = [$a[$key] ?? null, $b[$key] ?? null];
                }
            }
        }
        $at = CarbonImmutable::parse($seed->received);
        $errors = $query->where('s.id', $seed->stream_id)->where('e.environment', $seed->environment)
            ->whereIn('e.level', ['error', 'critical', 'alert', 'emergency']);
        $neighbors = (clone $errors)->whereBetween('e.received', [$at->subMinutes(5), $at->addMinutes(5)])
            ->where('e.id', '<>', $id)->latest('e.received')->limit(100)->get(['e.id', 'e.issue_id', 'e.message', 'e.received']);
        $shape = fn ($message) => preg_replace('/\b(?:[a-f0-9-]{12,}|[0-9]+)\b/i', '#', (string) $message);
        $groups = $neighbors->groupBy(fn ($row) => $row->issue_id == $seed->issue_id ? 'incident' : $shape($row->message))
            ->sortByDesc(fn ($group) => $group->count())->take(5);
        $deploy = DB::table('deployments')->where('stream_id', $seed->stream_id)->where('environment', $seed->environment)
            ->whereBetween('created_at', [$at->subHour(), $at])->latest('created_at')->first();
        $before = $after = 0;
        if ($deploy) {
            $start = CarbonImmutable::parse($deploy->created_at);
            $errors->where('e.issue_id', $seed->issue_id);
            $before = (clone $errors)->where('e.received', '>=', $start->subHour())->where('e.received', '<', $start)->count();
            $after = $errors->whereBetween('e.received', [$start, $at])->count();
        }

        return compact('seed', 'folder', 'other', 'diff', 'groups', 'deploy', 'before', 'after');
    }
}
