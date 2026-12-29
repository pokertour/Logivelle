<?php

namespace App;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class LogReview
{
    private $block;

    private array $payloads = [];

    private array $policies = [];

    private array $rules = [];

    private array $parser;

    private $targets;

    public function __construct(private object $source)
    {
        $this->parser = LogParser::configuration($source);
        $this->targets = StreamRouting::targets($source)->get()->keyBy('id');
        if ($source->routing_version) {
            $this->rules = decrypt(StreamRouting::revision($source, $source->routing_version)->value('definition'));
        }
    }

    private function rows()
    {
        return Operations::events($this->source->project_id)->where('s.id', $this->source->id)
            ->select(['e.id', 'e.issue_id', 'e.payload', 'e.block_id', 'e.received', 'e.parse_state', 'e.json_bytes', 'e.environment']);
    }

    private function read($row): ?array
    {
        try {
            if ($row->block_id && $this->block !== $row->block_id) {
                $b = DB::table('log_blocks')->where('stream_id', $this->source->id)->find($row->block_id);
                if (! $b) {
                    return null;
                }
                $this->payloads = json_decode(Archive::decoded($b), true, 512, JSON_THROW_ON_ERROR);
                $this->block = $row->block_id;
            }

            return json_decode($row->block_id ? ($this->payloads[$row->id] ?? '') : $row->payload, true, 64, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return null;
        }
    }

    public function analyze(): array
    {
        $rules = [];
        foreach (LogPolicy::suggestions() as $name => $_) {
            $rules[] = LogPolicy::rule($name, 0);
        }
        $names = array_keys(LogPolicy::suggestions());
        $counts = [];
        foreach ($this->rows()->orderByDesc('e.received')->orderByDesc('e.id')->limit(1000)->cursor() as $row) {
            $event = $this->read($row);
            $key = $event ? ($names[StreamRouting::first($event, $rules)] ?? 'Other') : 'Unavailable';
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        return $counts;
    }

    private function privacy($stream): Privacy
    {
        $p = $stream->project_id;

        return $this->policies[$stream->id] ??= new Privacy($p, Privacy::resolve(Privacy::layers($p, $stream->id), $p, $stream->id));
    }

    private function plan($row, string $mode): array|string
    {
        $old = $this->read($row);
        if (! $old) {
            return 'Unavailable';
        }
        $event = $old;
        $destination = $this->source;
        $native = $row->parse_state === 'native';
        if ($mode !== 'route') {
            $line = $old['context']['_raw'] ?? null;
            if ($native || ! is_string($line) || $line === '') {
                return 'Missing raw line';
            }
            try {
                $event = LogParser::parse($line, $this->parser);
            } catch (ValidationException) {
                return 'Parser skipped';
            }
            if (! $event || ($event['context']['_parser'] ?? '') !== 'matched') {
                return 'Parser skipped';
            }
            if (isset($old['context']['_agent'])) {
                $event['context']['_agent'] = $old['context']['_agent'];
            }
            if (isset($old['context']['_agent'])) {
                $event['environment'] = $row->environment;
            }
            $event['environment'] ??= $row->environment;
            if (! is_string($event['environment']) || mb_strlen($event['environment']) > 80) {
                return 'Parser skipped';
            }
        }
        $columns = [];
        $this->privacy($this->source)->apply($event, $columns);
        if ($mode !== 'parse') {
            $match = StreamRouting::first($event, $this->rules);
            if ($match !== null) {
                $rule = $this->rules[$match];
                if ($rule['copy']) {
                    return 'Copy rule';
                }
                $destination = $this->targets->get($rule['target']);
                if (! $destination) {
                    return 'Unavailable';
                }
                $rules = $native && $destination->native_rules ? json_decode($destination->native_rules, true) : [];
                if ($rules) {
                    $columns = NativeRules::apply($event, $rules);
                }
                $this->privacy($destination)->apply($event, $columns, $rules);
            } elseif ($mode === 'route') {
                return 'Unchanged';
            }
        }
        if ($event === $old && $destination->id === $this->source->id) {
            return 'Unchanged';
        }
        $env = $event['environment'] ?? 'production';
        $json = json_encode($event, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $fields = $columns + Operations::index($event) + ['level' => $event['level'], 'environment' => $env, 'message' => $event['message'], 'payload' => $json,
            'json_bytes' => strlen($json), 'block_id' => null, 'parse_state' => $native ? 'native' : ($event['context']['_parser'] ?? 'matched'),
            'field_ip' => null, 'field_user' => null, 'field_category' => null, 'original_level' => null];
        $key = ['stream_id' => $destination->id, 'fingerprint' => StreamRouting::fingerprint($event, $env)];

        return [$key, $fields, hash('sha256', serialize([$row->issue_id, $old, $key, $fields]))];
    }

    public function simulate(int $user, string $from, string $to, string $mode): int
    {
        $manifest = [];
        $summary = ['bytes' => 0, 'counts' => [], 'targets' => []];
        foreach ($this->rows()->whereBetween('e.received', [$from, $to])->orderBy('e.id')->limit(501)->cursor() as $i => $row) {
            if ($i >= 500) {
                throw ValidationException::withMessages(['period' => __('More than 500 events. Choose a shorter period.')]);
            }
            $plan = $this->plan($row, $mode);
            if (is_string($plan)) {
                $summary['counts'][$plan] = ($summary['counts'][$plan] ?? 0) + 1;

                continue;
            }
            $id = $plan[0]['stream_id'];
            $summary['targets'][$id] = ($summary['targets'][$id] ?? 0) + 1;
            $summary['bytes'] += strlen($plan[1]['payload']);
            $manifest[$row->id] = $plan[2];
        }

        return DB::table('log_replays')->insertGetId(['stream_id' => $this->source->id, 'user_id' => $user, 'state' => 'preview',
            'mode' => $mode, 'version' => $this->source->routing_version, 'manifest' => json_encode($manifest),
            'summary' => json_encode($summary + compact('from', 'to')), 'created_at' => now(), 'updated_at' => now()]);
    }

    public static function tick(): void
    {
        DB::table('log_replays')->where('state', '!=', 'queued')->where('updated_at', '<', now()->subDay())->delete();
        $job = DB::table('log_replays')->where('state', 'queued')->oldest('updated_at')->first();
        if (! $job) {
            return;
        }
        try {
            $source = DB::table('streams')->where('deleting', false)->find($job->stream_id);
            $user = User::find($job->user_id);
            if (! $source || ! $user || $source->routing_version != $job->version ||
                ! DB::table('projects')->where('deleting', false)->find($source->project_id) ||
                (! $user->admin && ! \App\Access::members()->where(['user_id' => $user->id, 'project_id' => $source->project_id, 'role' => 'admin'])->exists())) {
                throw new \RuntimeException;
            }
            $review = new self($source);
            $manifest = json_decode($job->manifest, true);
            $offset = $job->processed + $job->skipped;
            $ids = array_slice($manifest, $offset, 50, true);
            $rows = $review->rows()->whereIn('e.id', array_keys($ids))->get()->keyBy('id');
            $updates = [];
            foreach ($ids as $id => $digest) {
                if (! $rows->has($id)) {
                    continue;
                }
                $plan = $review->plan($rows[$id], $job->mode);
                if (is_array($plan) && hash_equals($digest, $plan[2])) {
                    $updates[$id] = $plan;
                }
            }
            DB::transaction(function () use ($job, $rows, $updates, $ids, $offset, $manifest) {
                $current = DB::table('log_replays')->lockForUpdate()->find($job->id);
                if (! $current || $current->state !== 'queued' || $current->processed + $current->skipped !== $offset) {
                    return;
                }
                $source = DB::table('streams')->where('deleting', false)->lockForUpdate()->find($job->stream_id);
                if (! $source || $source->routing_version != $job->version) {
                    throw new \RuntimeException;
                }
                $eligible = StreamRouting::targets($source)->pluck('id')->all();
                $count = 0;
                foreach ($updates as $id => [$key,$fields]) {
                    if ($key['stream_id'] != $source->id && ! in_array($key['stream_id'], $eligible)) {
                        continue;
                    }
                    $original = $rows[$id];
                    $row = DB::table('events')->lockForUpdate()->find($id);
                    if (! $row || $row->issue_id != $original->issue_id || $row->block_id != $original->block_id || $row->payload !== $original->payload) {
                        continue;
                    }
                    DB::table('issues')->insertOrIgnore($key + ['status' => 'resolved', 'last_seen' => $row->received, 'environment' => $fields['environment'], 'severity' => array_search($fields['level'], Operations::LEVELS, true)]);
                    $issue = DB::table('issues')->where($key)->firstOrFail();
                    DB::table('events')->where('id', $id)->update($fields + ['issue_id' => $issue->id]);
                    $count++;
                }
                DB::table('log_replays')->where('id', $job->id)->update(['processed' => $job->processed + $count, 'skipped' => $job->skipped + count($ids) - $count, 'state' => $offset + count($ids) >= count($manifest) ? 'done' : 'queued', 'updated_at' => now()]);
            }, 3);
        } catch (\Throwable) {
            DB::table('log_replays')->where('id', $job->id)->where('state', 'queued')->update(['state' => 'failed', 'updated_at' => now()]);
        }
    }
}
