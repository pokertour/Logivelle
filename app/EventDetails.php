<?php

namespace App;

use Illuminate\Database\Query\Builder;

final class EventDetails
{
    /** The caller supplies a query restricted to authorized streams. */
    public static function load(Builder $base, ?int $id): ?object
    {
        $selected = $id ? (clone $base)->where('e.id', $id)->first(['e.*', 'i.severity', 'p.incident_rank', 'i.assignee', 'i.regression', 'i.muted_until', 'i.summary', 'i.stream_id', 'i.status', 'p.name as project', 'p.id as project_id', 's.name as stream']) : null;
        if ($selected && $selected->block_id) {
            $selected->message = $selected->summary ?? $selected->message;
            try {
                $selected->payload = Archive::payload($selected);
            } catch (\Throwable) {
                $selected->payload = json_encode(['error' => __('Archived details unavailable.')]);
            }
        }

        return $selected;
    }
}
