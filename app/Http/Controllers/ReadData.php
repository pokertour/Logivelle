<?php

namespace App\Http\Controllers;

use App\Alerts;
use App\Archive;
use App\Instance;
use App\Models\User;
use App\Security;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReadData
{
    private function project(int $project)
    {
        return Alerts::projects(auth()->user())->find($project) ?? abort(403);
    }

    private function own(int $project)
    {
        return DB::table('read_tokens')->where('project_id', $project)->where('user_id', auth()->id())->where('expires_at', '>', now());
    }

    public function index(int $project)
    {
        $app = $this->project($project);
        $tokens = $this->own($project)->get(['id', 'scope', 'expires_at']);
        $streams = DB::table('streams')->where('project_id', $project)->pluck('name', 'id');

        return view('data', compact('app', 'tokens', 'streams'));
    }

    public function issue(Request $request, int $project)
    {
        $this->project($project);
        $scope = $request->validate(['scope' => 'required|in:metadata,events,incidents'])['scope'];
        $key = 'lv_read_'.bin2hex(random_bytes(32));
        DB::transaction(function () use ($project, $scope, $key) {
            DB::table('users')->lockForUpdate()->find(auth()->id());
            abort_if($this->own($project)->count() >= Instance::limit(), 429);
            $id = DB::table('read_tokens')->insertGetId(['project_id' => $project, 'user_id' => auth()->id(), 'digest' => hash('sha256', $key), 'scope' => $scope, 'expires_at' => now()->addDays(30)]);
            Security::record('read.created', 'token:'.$id.'/'.$scope);
        });

        return redirect('/'.$project.'/data')->with('read_key', encrypt($key));
    }

    public function revoke(int $project, int $id)
    {
        $this->project($project);
        abort_unless($this->own($project)->where('id', $id)->delete(), 404);
        Security::record('read.revoked', 'token:'.$id);

        return back()->with('toast', __('Saved'));
    }

    private function query(Request $request, int $project)
    {
        $filters = $request->validate(['stream' => 'nullable|integer|min:1', 'level' => 'nullable|in:debug,info,notice,warning,error,critical,alert,emergency', 'before' => 'nullable|integer|min:1']);

        return DB::table('events as e')->join('issues as i', 'i.id', 'e.issue_id')->join('streams as s', 's.id', 'i.stream_id')->where('s.project_id', $project)
            ->when($filters['stream'] ?? null, fn ($q, $id) => $q->where('s.id', $id))
            ->when($filters['level'] ?? null, fn ($q, $level) => $q->where('e.level', $level))
            ->when($filters['before'] ?? null, fn ($q, $id) => $q->where('e.id', '<', $id))
            ->select('e.id', 'i.stream_id', 'e.received', 'e.level', 'e.environment', 'e.issue_id');
    }

    private function expand($row)
    {
        try {
            $row->event = json_decode(Archive::payload($row), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            $row->event = null;
            $row->archive_unavailable = true;
        }
        unset($row->payload,$row->block_id);

        return $row;
    }

    public function api(Request $request, string $resource)
    {
        $token = DB::table('read_tokens')->where('digest', hash('sha256', (string) $request->bearerToken()))->where('expires_at', '>', now())->first() ?? abort(401);
        $user = User::find($token->user_id) ?? abort(401);
        $app = Alerts::projects($user)->find($token->project_id) ?? abort(403);
        abort_unless($resource === $token->scope, 403);
        if ($resource === 'incidents') {
            $request->validate(['before' => 'nullable|integer|min:1']);
            $query = DB::table('issues as i')->join('streams as s', 's.id', 'i.stream_id')->where('s.project_id', $app->id)->where('i.severity', '>=', $app->incident_rank)
                ->when($request->integer('before'), fn ($q, $id) => $q->where('i.id', '<', $id))->select('i.id', 'i.status', 'i.stream_id', 'i.severity', 'i.last_seen')->orderByDesc('i.id');
        } else {
            $query = $this->query($request, $app->id)->orderByDesc('e.id');
            if ($resource === 'events') {
                $query->addSelect('e.payload', 'e.block_id');
            }
        }
        $rows = $query->limit(51)->get();
        $more = $rows->count() > 50;
        if ($more) {
            $rows->pop();
        }
        if ($resource === 'events') {
            $rows->each(fn ($row) => $this->expand($row));
        }

        return ['data' => $rows, 'next_before' => $more ? $rows->last()->id : null];
    }

    public function download(Request $request, int $project, string $format)
    {
        $this->project($project);
        $query = $this->query($request, $project)->addSelect('e.payload', 'e.block_id');
        $max = (clone $query)->max('e.id') ?? 0;
        Security::record('events.export', 'project:'.$project.'/'.$format);

        return response()->streamDownload(function () use ($format, $query, $max) {
            $output = fopen('php://output', 'wb');
            $csv = $format === 'csv';
            if ($csv) {
                fputcsv($output, ['id', 'stream_id', 'received', 'level', 'environment', 'issue_id', 'event_json', 'archive_unavailable'], ',', '"', '');
            }
            if ($format === 'json') {
                echo '[';
            }
            $first = true;
            foreach ($query->where('e.id', '<=', $max)->lazyById(100, 'e.id', 'id') as $row) {
                $row = $this->expand($row);
                if ($csv) {
                    $env = preg_match('/^[\s\x00-\x20]*[=+@-]/u', $row->environment) ? "'".$row->environment : $row->environment;
                    fputcsv($output, [$row->id, $row->stream_id, $row->received, $row->level, $env, $row->issue_id, json_encode($row->event, JSON_THROW_ON_ERROR), isset($row->archive_unavailable) ? 1 : 0], ',', '"', '');
                } else {
                    if (! $first && $format === 'json') {
                        echo ',';
                    }
                    echo json_encode($row,JSON_THROW_ON_ERROR)."\n";
                }
                $first = false;
            }
            if ($format === 'json') {
                echo ']';
            }
        }, "logivelle-$project.$format", ['Content-Type' => ['csv' => 'text/csv', 'json' => 'application/json', 'ndjson' => 'application/x-ndjson'][$format]]);
    }
}
