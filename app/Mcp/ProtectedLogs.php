<?php

namespace App\Mcp;

use App\Operations;
use App\Privacy;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Response;

final class ProtectedLogs
{
    // Never pass through arbitrary strings, even for events ingested before the policy changed.
    public static function read(ScopedTool $tool, int $project, array $args, string $mode): Response
    {
        $denied = fn () => Response::error('Restricted by privacy policy');
        if (($args['query'] ?? '') !== '' || ($args['group_by'] ?? 'level') !== 'level' || ($args['compare'] ?? false)) {
            return $denied();
        }
        $events = Operations::events($project)->where('s.deleting', false);
        if (isset($args['stream_id'])) {
            $events->where('s.id', $args['stream_id']);
        }
        if ($tool instanceof Event) {
            $events->where('e.id', $args['event_id']);
        } else {
            $events->whereBetween('e.received', [now()->subHours($args['hours'] ?? 24), now()]);
            if (isset($args['before_id'])) {
                $events->where('e.id', '<', $args['before_id']);
            }
        }
        if ($tool instanceof Statistics) {
            return Response::json(['total' => (clone $events)->count(), 'groups' => $events->selectRaw('e.level as label,count(*) as hits')->groupBy('e.level')->get()]);
        }
        if ($tool instanceof Streams) {
            return Response::json(DB::table('streams')->where('project_id', $project)->where('deleting', false)->get(['id']));
        }
        if (! $tool instanceof Event && ! $tool instanceof SearchLogs) {
            return $denied();
        }
        $privacy = new Privacy($project, Privacy::resolve(Privacy::layers($project), $project));
        $rows = $events->orderByDesc('e.id')->limit(50)->get(['e.id', 'e.received', 'e.level', 's.id as stream_id', 'e.issue_id', 'e.http_status', 'e.field_ip', 'e.field_user']);
        foreach ($rows as $row) {
            foreach (['ip', 'user'] as $kind) {
                $key = 'field_'.$kind;
                if ($row->$key !== null) {
                    $row->$key = $mode === 'Masked' ? '[masked]' : $privacy->token('mcp_'.$kind, $row->$key);
                }
            }
        }
        if ($tool instanceof Event) {
            return $rows->isEmpty() ? Response::error('Event unavailable') : Response::json((array) $rows->first());
        }

        return Response::json($rows);
    }
}
