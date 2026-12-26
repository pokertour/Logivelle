<?php

namespace App;

final class LogWindow
{
    public static function around(int $project, object $anchor, int $size, bool $all): array
    {
        $base = Operations::events($project)->where('s.deleting', false)
            ->when(! $all, fn ($q) => $q->where('s.id', $anchor->stream_id));
        $side = function (string $op, string $direction) use ($anchor, $base, $size) {
            return (clone $base)->where(fn ($q) => $q->where('e.received', $op, $anchor->received)
                ->orWhere(fn ($q) => $q->where('e.received', $anchor->received)->where('e.id', $op, $anchor->id)))
                ->orderBy('e.received', $direction)->orderBy('e.id', $direction)->limit($size)
                ->select('e.id', 'e.received', 'e.level', 's.name as stream')
                ->selectRaw("coalesce(nullif(e.message,''),i.summary) as message")->get()
                ->map(fn ($r) => ['id' => $r->id, 'received' => $r->received, 'level' => $r->level, 'stream' => $r->stream, 'message' => mb_substr(LogParser::clean((string) $r->message), 0, 240)]);
        };

        return ['before' => $side('<', 'desc')->reverse()->values()->all(), 'after' => $side('>','asc')->all()];
    }
}
