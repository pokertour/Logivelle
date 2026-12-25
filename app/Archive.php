<?php

namespace App;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class Archive
{
    public static function disk(string $driver, array $options)
    {
        if (in_array($driver, ['path', 'nfs'])) {
            $root = realpath(config('archives.root'));
            $dir = $root ? realpath($root.'/'.$options['folder']) : false;
            if (! $dir || ! str_starts_with($dir, $root.DIRECTORY_SEPARATOR) || ! is_dir($dir)) {
                throw new RuntimeException('Mount unavailable');
            }
            if ($driver === 'nfs' && ! is_file($dir.'/.logivelle-volume')) {
                throw new RuntimeException('Missing volume marker');
            }
            $config = ['driver' => 'local', 'root' => $dir];
        } elseif ($driver === 's3') {
            $config = ['driver' => 's3', 'bucket' => $options['bucket'], 'key' => $options['username'], 'secret' => $options['password'], 'region' => $options['region'], 'http' => ['timeout' => 15, 'connect_timeout' => 4], 'retries' => 1];
            if ($url = config('archives.s3_endpoint')) {
                $config += ['endpoint' => $url, 'use_path_style_endpoint' => true];
            }
        } else {
            if (($driver !== 'ftps' && ! config('archives.allow_ftp')) || ! in_array($options['host'], config('archives.ftp_hosts'), true)) {
                throw new RuntimeException('Host not allowed');
            }
            $config = ['driver' => 'ftp', 'port' => config('archives.ftp_port', 21), 'host' => $options['host'], 'root' => $options['folder'], 'username' => $options['username'], 'password' => $options['password'], 'ssl' => $driver === 'ftps', 'passive' => true, 'ignorePassiveAddress' => true, 'timeout' => 8, 'maxTries' => 1];
        }

        return Storage::build($config + ['throw' => true]);
    }

    private static function remote($block)
    {
        $destination = DB::table('destinations')->find($block->destination_id) ?? throw new RuntimeException;
        $project = DB::table('streams')->where('id', $block->stream_id)->value('project_id');
        if ($destination->project_id !== $project) {
            throw new RuntimeException;
        }

        return self::disk($destination->driver, decrypt($destination->settings));
    }

    public static function probe($driver, $options)
    {
        $disk = self::disk($driver, $options);
        $path = 'logivelle/probe-'.Str::uuid();
        $sample = random_bytes(64);
        $disk->put($path, $sample);
        try {
            if ($disk->get($path) !== $sample) {
                throw new RuntimeException;
            }
        } finally {
            $disk->delete($path);
        }
    }

    public static function read($block): string
    {
        $data = $block->destination_id ? self::remote($block)->get($block->path) : $block->body;
        if (is_resource($data)) {
            $data = stream_get_contents($data);
        }
        if (! is_string($data) || hash('sha256', $data) !== $block->checksum) {
            throw new RuntimeException('Invalid archive');
        }

        return $data;
    }

    // Read one body at a time. Never modify archive contents during verification.
    public static function verify(int $limit, bool $dueOnly = true): array
    {
        $ids = DB::table('log_blocks')->where('ready', true)
            ->whereExists(fn ($q) => $q->from('events')->whereColumn('events.block_id', 'log_blocks.id'))
            ->when($dueOnly, fn ($q) => $q->where(fn ($w) => $w->whereNull('checked_at')->orWhere('checked_at', '<', now()->subDay())))
            ->orderByRaw('case when checked_at is null then 0 else 1 end')->orderBy('checked_at')->orderBy('id')
            ->limit(max(1, min(1000, $limit)))->pluck('id');
        $failed = $checked = 0;
        foreach ($ids as $id) {
            $block = DB::table('log_blocks')->find($id);
            if (!$block) {
                continue;
            }
            try {
                $data = self::decoded($block);
                $items = json_decode($data, true, 512, JSON_THROW_ON_ERROR);
                $bad = !is_array($items) || !$items;
                foreach (DB::table('events')->where('block_id', $id)->pluck('id') as $event) {
                    if (!is_string($items[$event] ?? null) || !json_validate($items[$event])) {
                        $bad = true;
                        break;
                    }
                }
            } catch (\Throwable) {
                $bad = true;
            }
            if (DB::table('log_blocks')->where('id', $id)->update(['checked_at'=>now(), 'check_failed'=>$bad])) {
                $checked++;
                if ($bad) {
                    $failed++;
                    logger()->error('Archive verification failed', ['block_id'=>$id]);
                }
            }
        }

        return compact('checked', 'failed');
    }

    public static function payload($event): string
    {
        if (! $event->block_id) {
            return $event->payload;
        }
        $block = DB::table('log_blocks')->where('stream_id', $event->stream_id)->find($event->block_id) ?? throw new RuntimeException;
        $json = self::decoded($block);

        return json_decode($json, true, 512, JSON_THROW_ON_ERROR)[$event->id] ?? throw new RuntimeException;
    }

    // Called inside the deletion transaction, before removing any remote files.
    public static function retireStreams(int $project, ?int $stream = null): void
    {
        $targets = DB::table('streams')->where('project_id', $project)
            ->when($stream, fn ($q) => $q->where('id', $stream));
        $targets->update(['deleting' => true, 'digest' => null, 'key_expires_at' => null]);
        foreach (['issues', 'monitors', 'deployments', 'ingest_counts'] as $table) {
            DB::table($table)->whereIn('stream_id', (clone $targets)->select('id'))->delete();
        }
    }

    public static function collect(?int $project = null, ?int $stream = null): int
    {
        $failures = 0;
        $orphans = DB::table('log_blocks')->when($stream, fn ($q) => $q->where('stream_id', $stream))->whereNotExists(fn ($q) => $q->from('events')->whereColumn('events.block_id', 'log_blocks.id'))
            ->where(fn ($q) => $q->where('ready', true)->orWhere('created_at', '<', now()->subHour()))
            ->when($project, fn ($q) => $q->whereIn('stream_id', DB::table('streams')->where('project_id', $project)->select('id')));
        foreach ($orphans->select(['id', 'path', 'destination_id', 'stream_id'])->lazyById(100) as $block) {
            try {
                if ($block->destination_id) {
                    $disk = self::remote($block);
                    if (! $disk->delete($block->path)) {
                        throw new RuntimeException('Deletion failed');
                    }
                }
                DB::table('log_blocks')->where('id', $block->id)->delete();
            } catch (\Throwable) {
                $failures++;
                Log::warning('Archive deletion pending', ['block' => $block->id]);
            }
        }

        // The stream identifies the owner of remote blocks until cleanup succeeds.
        DB::table('streams')->where('deleting', true)
            ->when($project, fn ($q) => $q->where('project_id', $project))
            ->when($stream, fn ($q) => $q->where('id', $stream))
            ->whereNotExists(fn ($q) => $q->from('log_blocks')->whereColumn('log_blocks.stream_id', 'streams.id'))
            ->delete();

        if ($stream === null) {
            DB::table('projects')->where('deleting', true)
                ->when($project, fn ($q) => $q->where('id', $project))
                ->whereNotExists(fn ($q) => $q->from('streams')->whereColumn('streams.project_id', 'projects.id'))
                ->delete();
        }

        return $failures;
    }

    public static function prune(): int
    {
        foreach (DB::table('streams as s')->join('projects as p', 'p.id', '=', 's.project_id')->get(['s.id', 's.retention_hours', 'p.days']) as $stream) {
            $cutoff = now()->startOfMinute()->floorMinutes(5)->subHours($stream->retention_hours ?? ($stream->days * 24));
            $issues = DB::table('issues')->where('stream_id', $stream->id);
            $expired = DB::table('events')->whereIn('issue_id', (clone $issues)->select('id'))->where('received', '<', $cutoff);
            while (($ids = $expired->limit(500)->pluck('id'))->isNotEmpty()) {
                DB::table('events')->whereIn('id', $ids)->delete();
            }
            $issues->whereNotExists(fn ($q) => $q->from('events')->whereColumn('events.issue_id', 'issues.id'))->delete();
        }

        return self::collect();
    }

    // A block shares one stream and one five-minute UTC window so expiration removes the entire object.
    public static function compact(int $limit = 100): int
    {
        $failures = 0;
        foreach (DB::table('streams')->orderBy('id')->get(['id','project_id']) as $stream) {
            $project = null;
            $pending = DB::table('events')->whereNull('block_id')->whereIn('issue_id', DB::table('issues')->select('id')->where('stream_id', $stream->id));
            try {
                while ($limit > 0 && ($first = (clone $pending)->orderBy('received')->value('received'))) {
                    $from = Carbon::parse($first)->startOfMinute()->floorMinutes(5);
                    $rows = (clone $pending)->where('received', '>=', $from)->where('received', '<', $from->copy()->addMinutes(5))->select(['id', 'payload'])->orderBy('id')->limit(500);
                    $chunk = [];
                    $bytes = 0;
                    foreach ($rows->cursor() as $row) {
                        $len = strlen($row->payload);
                        if ($chunk && $bytes + $len > 2097152) {
                            break;
                        }
                        $chunk[$row->id] = $row->payload;
                        $bytes += $len;
                    }
                    if (! $chunk) {
                        break;
                    }
                    $project ??= DB::table('projects')->find($stream->project_id);
                    self::write($stream, $project, $chunk);
                    $limit--;
                    DB::table('projects')->where('id', $project->id)->update(['archive_failure' => null]);
                }
            } catch (\Throwable) {
                DB::table('projects')->where('id', $stream->project_id)->update(['archive_failure' => now()]);
                Log::warning('Archive failed, retaining local details', ['stream' => $stream->id]);
                $failures++;
            }
            if (! $limit) {
                break;
            }
        }

        return $failures + self::collect();
    }

    public static function decoded($block): string
    {
        return ArchiveCodec::decode(self::read($block), $block->codec ?? 'gzip');
    }

    private static function stage(int $stream, int $project, ?int $destination, string $json, string $codec): int
    {
        $body = ArchiveCodec::encode($json, $codec);
        $suffix = $codec === 'gzip' ? 'gz' : 'zst';
        $path = "logivelle/$project/$stream/".Str::uuid().'.json.'.$suffix;
        $stored = $destination ? null : (DB::getDriverName() === 'pgsql' ? '\x'.bin2hex($body) : $body);
        $id = DB::table('log_blocks')->insertGetId([
            'stream_id'=>$stream, 'destination_id'=>$destination, 'path'=>$path, 'codec'=>$codec,
            'checksum'=>hash('sha256',$body), 'body'=>$stored, 'bytes'=>strlen($body), 'created_at'=>now(),
        ]);
        try {
            if (!$destination && DB::getDriverName() === 'sqlite') {
                DB::table('log_blocks')->where('id',$id)->update(['body'=>DB::raw('CAST(body AS BLOB)')]);
            }
            $block = DB::table('log_blocks')->find($id);
            if ($destination) {
                self::remote($block)->put($path,$body);
            }
            if (self::decoded($block) !== $json) {
                throw new RuntimeException('Archive round trip failed');
            }

            return $id;
        } catch (\Throwable $e) {
            DB::table('log_blocks')->where('id',$id)->update(['ready'=>true]);
            throw $e;
        }
    }

    public static function breakdown(int $project)
    {
        return DB::table('log_blocks as b')->join('streams as s','s.id','b.stream_id')
            ->where('s.project_id',$project)->where('b.ready',true)
            ->whereExists(fn($q)=>$q->from('events')->whereColumn('block_id','b.id'))
            ->groupBy('b.codec')->selectRaw('b.codec, count(*) as blocks, sum(b.bytes) as stored')->get();
    }

    public static function repack(int $limit = 10): int
    {
        $limit = max(1, min(10, $limit));
        $failed = 0;
        foreach (DB::table('projects')->where('repack',true)->where('deleting',false)->orderBy('id')->lazyById() as $app) {
            $pending = DB::table('log_blocks')->where('ready',true)->where('codec','!=',$app->archive_codec)
                ->whereIn('stream_id',DB::table('streams')->where('project_id',$app->id)->where('deleting',false)->select('id'))
                ->whereExists(fn($q)=>$q->from('events')->whereColumn('events.block_id','log_blocks.id'));
            $state = DB::table('projects')->where('id',$app->id)->where('repack',true)->where('archive_codec',$app->archive_codec);
            try {
                foreach ((clone $pending)->orderBy('id')->limit($limit)->pluck('id') as $oldId) {
                    if (!$state->exists()) {
                        break;
                    }
                    $limit--;
                    $old = DB::table('log_blocks')->find($oldId);
                    $json = self::decoded($old);
                    $items = json_decode($json,true,512,JSON_THROW_ON_ERROR);
                    $ids = DB::table('events')->where('block_id',$oldId)->pluck('id');
                    foreach ($ids as $event) {
                        if (!is_string($items[$event] ?? null) || !json_validate($items[$event])) {
                            throw new RuntimeException('Invalid source archive');
                        }
                    }
                    $newId = self::stage($old->stream_id,$app->id,$old->destination_id,$json,$app->archive_codec);
                    DB::transaction(function () use ($state,$oldId,$newId,$ids) {
                        if ((clone $state)->lockForUpdate()->first()) {
                            $changed = DB::table('events')->where('block_id',$oldId)->update(['block_id'=>$newId]);
                            if ($changed !== $ids->count()) {
                                throw new RuntimeException('Archive changed during conversion');
                            }
                        }
                        DB::table('log_blocks')->where('id',$newId)->update(['ready'=>true]);
                    });
                }
                if (!$pending->exists()) {
                    $state->update(['repack'=>false]);
                }
            } catch (\Throwable) {
                $state->update(['repack'=>false,'repack_failed'=>true]);
                Log::warning('Archive conversion paused', ['project'=>$app->id]);
                $failed++;
            }
            if ($limit < 1) {
                break;
            }
        }

        return $failed;
    }

    private static function write($stream, $project, $chunk)
    {
        $json = json_encode($chunk, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $codec = ArchiveCodec::available() ? $project->archive_codec : 'gzip';
        $id = self::stage($stream->id,$project->id,$project->destination_id,$json,$codec);
        try {
            DB::transaction(function () use ($id, $chunk) {
                $issues = DB::table('events as e')->join('issues as i', 'i.id', '=', 'e.issue_id')
                    ->whereIn('e.id', array_keys($chunk))->whereNull('i.summary')
                    ->select('e.issue_id', 'e.message')->orderBy('e.id')->get()->unique('issue_id');
                foreach ($issues as $row) {
                    DB::table('issues')->where('id', $row->issue_id)->whereNull('summary')->update(['summary' => $row->message]);
                }
                // MariaDB evaluates assignments left-to-right. Measure before clearing payload.
                $length = DB::getDriverName() === 'sqlite'
                    ? 'length(cast(payload as blob))'
                    : 'octet_length(payload)';
                $written = DB::table('events')->whereIn('id', array_keys($chunk))->whereNull('block_id')->update([
                    'json_bytes' => DB::raw($length),
                    'block_id' => $id,
                    'payload' => '',
                    'message' => '',
                ]);
                if ($written !== count($chunk)) {
                    throw new RuntimeException('Event changed during compaction');
                }
                DB::table('log_blocks')->where('id', $id)->update(['ready' => true]);
            });
        } catch (\Throwable $e) {
            DB::table('log_blocks')->where('id', $id)->update(['ready' => true]);
            throw $e;
        }
    }

    public static function stats(int $project)
    {
        $streams = DB::table('streams')->where('project_id', $project)->select('id');
        $rows = DB::table('events')->whereIn('issue_id', DB::table('issues')->whereIn('stream_id', $streams)->select('id'));
        $stats = $rows->selectRaw("count(*) total, sum(case when parse_state='native' then 1 else 0 end) native_count, sum(wire_bytes) input, sum(case when block_id is not null then json_bytes else 0 end) packed, sum(case when block_id is null then 1 else 0 end) pending, sum(case when parse_state='unmatched' then 1 else 0 end) unmatched, sum(case when parse_state='matched' then 1 else 0 end) matched")->first();
        $stats->orphaned = DB::table('log_blocks')->whereIn('stream_id', $streams)->where('ready', true)->whereNotExists(fn ($q) => $q->from('events')->whereColumn('events.block_id', 'log_blocks.id'))->count();
        $stats->compressed = DB::table('log_blocks')->whereIn('stream_id',$streams)->whereExists(fn ($q) => $q->from('events')->whereColumn('events.block_id','log_blocks.id'))->sum('bytes');

        return $stats;
    }
}
